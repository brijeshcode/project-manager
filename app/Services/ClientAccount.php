<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Support\Money;

class ClientAccount
{
    /** Payments received minus everything invoiced (sent invoices only), in the client's own currency; positive = credit. */
    public function balanceCents(Client $client): int
    {
        $t = $this->totals([$client->id])[$client->id];

        return $t['received'] - $t['billed'];
    }

    /** Same balance in the local currency; null when a row it rests on lacks a local amount. */
    public function localBalanceCents(Client $client): ?int
    {
        return $this->localBalances([$client->id])[$client->id];
    }

    /**
     * [client_id => ?int] the own-currency balance at the rates of the rows it is still open on: an amount owed at its newest
     * unpaid invoices' rates, a credit at its newest payments' rates. Rate gains/losses on settled rows stay out:
     * gain = (local received - local billed) - this.
     */
    public function localBalances(array $clientIds, ?array $totals = null): array
    {
        $clients = Client::whereIn('id', $clientIds)->get()->keyBy('id');
        $totals ??= $this->totals($clientIds);
        $owing = array_keys(array_filter($totals, fn ($t) => $t['received'] < $t['billed']));
        $credit = array_keys(array_filter($totals, fn ($t) => $t['received'] > $t['billed']));
        // ponytail: loads every row of clients with a balance; cap per client if histories grow very long
        $invoices = Invoice::whereIn('client_id', $owing)->where('status', 'sent')->latest('issued_on')->latest('id')
            ->get(['client_id', 'currency_id', 'total_cents as own', 'local_total_cents as local'])->groupBy('client_id');
        $payments = Payment::whereIn('client_id', $credit)->latest('paid_on')->latest('id')
            ->get(['client_id', 'currency_id', 'amount_cents as own', 'local_amount_cents as local'])->groupBy('client_id');
        $out = [];
        foreach ($totals as $id => $t) {
            $left = abs($t['received'] - $t['billed']);
            $sign = $t['received'] < $t['billed'] ? -1 : 1;
            $rows = ($sign < 0 ? $invoices : $payments)[$id] ?? collect();
            $local = 0;
            foreach ($rows->where('currency_id', $clients[$id]->currency_id) as $r) {
                if ($left <= 0) {
                    break;
                }
                if ($r->local === null) {
                    $local = null;
                    break;
                }
                $part = min($left, (int) $r->own);
                $local += $part === (int) $r->own ? (int) $r->local : intdiv($part * (int) $r->local + intdiv((int) $r->own, 2), max(1, (int) $r->own));
                $left -= $part;
            }
            if ($local !== null && $left > 0) { // rows in other currencies: the rest at today's rate
                $rate = LocalCurrency::rateFor($clients[$id]->currency);
                $local = $rate === null ? null : $local + Money::convert($left, $rate);
            }
            $out[$id] = $local === null ? null : $sign * $local;
        }

        return $out;
    }

    /**
     * [client_id => ['billed','received'] cents] in each client's own currency. Rows in another currency are
     * converted through the local currency at the client's active rate (skipped when it has none).
     */
    public function totals(array $clientIds): array
    {
        $clients = Client::whereIn('id', $clientIds)->get()->keyBy('id');
        $billed = Invoice::whereIn('client_id', $clientIds)->where('status', 'sent')->groupBy('client_id', 'currency_id')
            ->selectRaw('client_id, currency_id, sum(total_cents) as s, sum(local_total_cents) as l, sum(case when local_total_cents is null then 1 else 0 end) as n')->get();
        $received = Payment::whereIn('client_id', $clientIds)->groupBy('client_id', 'currency_id')
            ->selectRaw('client_id, currency_id, sum(amount_cents) as s, sum(local_amount_cents) as l, sum(case when local_amount_cents is null then 1 else 0 end) as n')->get();

        $fold = function ($groups) use ($clients) {
            $out = [];
            foreach ($groups as $g) {
                $client = $clients[$g->client_id];
                if ($g->currency_id === $client->currency_id) {
                    $v = (int) $g->s;
                } else {
                    $rate = LocalCurrency::rateFor($client->currency);
                    $v = $rate !== null && (int) $g->n === 0 ? Money::unconvert((int) $g->l, $rate) : 0;
                }
                $out[$g->client_id] = ($out[$g->client_id] ?? 0) + $v;
            }

            return $out;
        };
        $b = $fold($billed);
        $r = $fold($received);

        return collect($clientIds)->mapWithKeys(fn ($id) => [$id => ['billed' => (int) ($b[$id] ?? 0), 'received' => (int) ($r[$id] ?? 0)]])->all();
    }

    /** [client_id => ['billed','received','missing']] cents in the local currency; missing = rows without a local amount. */
    public function localTotals(array $clientIds): array
    {
        $billed = Invoice::whereIn('client_id', $clientIds)->where('status', 'sent')->groupBy('client_id')
            ->selectRaw('client_id, coalesce(sum(local_total_cents), 0) as s, sum(case when local_total_cents is null then 1 else 0 end) as n')->get()->keyBy('client_id');
        $received = Payment::whereIn('client_id', $clientIds)->groupBy('client_id')
            ->selectRaw('client_id, coalesce(sum(local_amount_cents), 0) as s, sum(case when local_amount_cents is null then 1 else 0 end) as n')->get()->keyBy('client_id');

        return collect($clientIds)->mapWithKeys(fn ($id) => [$id => [
            'billed' => (int) ($billed[$id]->s ?? 0),
            'received' => (int) ($received[$id]->s ?? 0),
            'missing' => (int) ($billed[$id]->n ?? 0) + (int) ($received[$id]->n ?? 0),
        ]])->all();
    }

    public function softBalanceCents(Project $project): int
    {
        // float sum then clamp: absurd stored budgets must not overflow into a float/TypeError
        $budget = (int) min((float) PHP_INT_MAX / 2, $project->modules->sum(fn ($m) => (float) Money::toCents($m->budgetAmount() ?? '0')));
        $paid = (int) Payment::where('project_id', $project->id)->where('client_id', $project->client_id)->sum('amount_cents');

        return max(0, $budget - $paid);
    }
}
