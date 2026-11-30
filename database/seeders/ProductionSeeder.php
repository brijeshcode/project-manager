<?php

namespace Database\Seeders;

use App\Enums\PaymentType;
use App\Enums\RecurringFrequency;
use App\Models\BankAccount;
use App\Models\BillableLine;
use App\Models\Client;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Module;
use App\Models\Payment;
use App\Models\Project;
use App\Models\RecurringCharge;
use App\Models\Task;
use App\Models\User;
use App\Services\ExchangeRates;
use App\Services\LocalCurrency;
use App\Support\Money;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Real clients and projects for production, plus a bank account. Safe to run more than once: nothing already there
 * is duplicated or changed, and no past subscription periods are billed by the scheduler.
 * Clients (projects, modules, tasks) and history (subscriptions, sent invoices, payments, expenses) come from
 * data/production-history.json when present.
 * Run: php artisan db:seed --class=ProductionSeeder
 */
class ProductionSeeder extends Seeder
{
    /** Override in tests; defaults to database/seeders/data/production-history.json. */
    public ?string $historyPath = null;

    public function run(): void
    {
        $path = $this->historyPath ?? database_path('seeders/data/production-history.json');
        $data = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];

        foreach ($data['clients'] ?? [] as $c) {
            $client = Client::firstOrCreate(['name' => $c['name']], [
                'currency' => $c['currency'] ?? 'USD',
                'contact_name' => $c['name'],
                'contact_phone' => $c['phone'] ?? null,
                'country' => $c['country'] ?? null,
                'notes' => 'Contact via WhatsApp or Skype.',
            ] + ($c['company'] ?? []));

            // portal login, as Clients\Show::addLogin makes it; an existing user (and its password) is left alone
            if (isset($c['login'])) {
                $login = User::firstOrCreate(['email' => $c['login']], ['name' => $c['name'], 'password' => Hash::make('password'), 'client_id' => $client->id]);
                if ($login->wasRecentlyCreated) {
                    $login->forceFill(['email_verified_at' => now()])->save();
                    $login->assignRole('client');
                }
            }

            $projects = [];
            foreach ($c['projects'] ?? [] as $p) {
                $projects[$p['name']] = Project::firstOrCreate(
                    ['client_id' => $client->id, 'name' => $p['name']],
                    ['status' => isset($p['completed']) ? 'completed' : 'active', 'completed_at' => $p['completed'] ?? null, 'initial_budget' => $p['budget'] ?? 0],
                );
                $this->seedModules($projects[$p['name']], $p['modules'] ?? []);
                isset($p['pending']) && $this->seedModules($projects[$p['name']], ['Pending tasks' => $p['pending']], pending: true);
            }
        }

        BankAccount::firstOrCreate(['label' => 'PNB Nehru Palace Jaipur'], [
            'account_name' => 'Brijesh', 'bank_name' => 'Punjab National Bank', 'account_number' => '4064001500081447', 'ifsc_swift' => '',
        ]);

        if (Settings::get('number_format') === null) {
            Settings::set('number_format', 'indian', 'system');
        }

        $staff = User::whereNull('client_id')->orderBy('id')->first();
        if ($staff && ! app(ExchangeRates::class)->active('USD')) {
            app(ExchangeRates::class)->setRate('USD', '92', $staff);
        }

        $this->seedHistory($data);
    }

    /**
     * Modules and their tasks, all in the project's done column; $pending tasks are hidden drafts in the first
     * column instead. Needs a user as the tasks' creator.
     */
    private function seedModules(Project $project, array $modules, bool $pending = false): void
    {
        $creator = User::whereNull('client_id')->orderBy('id')->value('id'); // staff, not a portal login
        if (! $modules || ! $creator) {
            return;
        }
        $done = $project->columns()->where('stage', 'done')->value('id');
        foreach ($modules as $name => $tasks) {
            $module = Module::firstOrCreate(['project_id' => $project->id, 'name' => $name], ['position' => $project->modules()->count() + 1, 'client_visible' => ! $pending]);
            foreach ($tasks as $title) {
                Task::firstOrCreate(['module_id' => $module->id, 'title' => $title], $pending
                    ? ['creator_id' => $creator, 'status' => 'draft', 'client_visible' => false]
                    // delivered long ago: already accepted, so not on the client's approval list
                    : ['creator_id' => $creator, 'status' => 'published', 'client_visible' => true, 'board_column_id' => $done, 'client_approval' => 'approved']);
            }
        }
    }

    /** Subscriptions, sent invoices with their lines, and payments. Records whose client is missing are skipped. */
    private function seedHistory(array $data): void
    {
        $n = ['subscriptions' => 0, 'invoices' => 0, 'payments' => 0, 'skipped' => 0];
        $clients = Client::pluck('id', 'name');
        $currencies = Client::get()->pluck('currency', 'name');
        // the client's own project first; else one of another client's (e.g. Nick's project paid by David)
        $project = fn (int $clientId, ?string $name) => $name ? Project::where('name', $name)->orderByRaw('client_id = ? desc', [$clientId])->value('id') : null;
        $month = fn (string $ym) => Carbon::createFromFormat('!Y-m', $ym);
        // an invoice takes the rate of the client's payment nearest its issue date; no payments -> current rate
        $paidRates = collect($data['payments'] ?? [])->filter(fn ($p) => isset($p['exchange_rate']));
        $rateFor = fn (string $client, string $date) => $paidRates
            ->filter(fn ($p) => $p['client'] === $client)
            ->sortBy(fn ($p) => abs(strtotime($p['paid_on']) - strtotime($date)))
            ->first()['exchange_rate'] ?? LocalCurrency::rateFor($currencies[$client] ?? 'USD');

        foreach ($data['subscriptions'] ?? [] as $s) {
            $cid = $clients[$s['client']] ?? null;
            if (! $cid || RecurringCharge::where('client_id', $cid)->where('description', $s['description'])->exists()) {
                $n['skipped']++;

                continue;
            }
            $start = $month($s['first_period']);
            $charge = RecurringCharge::create([
                'client_id' => $cid, 'project_id' => $project($cid, $s['project'] ?? null), 'description' => $s['description'],
                'amount_cents' => Money::toCents((string) $s['amount']), 'frequency' => RecurringFrequency::Monthly, 'due_day' => 1,
                'next_due_on' => $start, 'active' => false, 'pass_through' => (bool) ($s['pass_through'] ?? false),
            ]);
            if ($s['active']) {
                // older ones were billed by hand (past months not billed); one starting this month or later bills from its start
                $charge->startApproved($start->gte(today()->startOfMonth()), today());
            } else {
                $end = $month($s['last_period'])->endOfMonth();
                $charge->forceFill(['client_state' => RecurringCharge::ENDED, 'client_approved_at' => $start, 'ended_at' => $end, 'ends_on' => $end->toDateString(), 'next_due_on' => $end->copy()->addDay()->startOfDay()])->save();
            }
            $n['subscriptions']++;
        }

        foreach ($data['invoices'] ?? [] as $inv) {
            $cid = $clients[$inv['client']] ?? null;
            if (! $cid || Invoice::where('number', $inv['number'])->exists()) {
                $n['skipped']++;

                continue;
            }
            DB::transaction(function () use ($inv, $cid, $project, $rateFor, $currencies) {
                $rate = $inv['exchange_rate'] ?? $rateFor($inv['client'], $inv['issued_on']);
                $rate = $rate === null ? null : number_format((float) $rate, 6, '.', '');
                $lines = array_map(fn ($l) => $l + [
                    'cents' => Money::toCents((string) $l['amount']),
                    'unit_cents' => Money::toCents((string) $l['unit_price']),
                    'project_id' => $project($cid, $l['project'] ?? null),
                    'charge_id' => ($l['subscription'] ?? null) ? RecurringCharge::where('client_id', $cid)->where('description', $l['subscription'])->value('id') : null,
                ], $inv['lines']);
                $subtotal = array_sum(array_column($lines, 'cents'));
                $invoice = Invoice::create([
                    'number' => $inv['number'], 'client_id' => $cid, 'status' => 'sent', 'issued_on' => $inv['issued_on'], 'due_on' => null,
                    'currency' => $currencies[$inv['client']] ?? 'USD', 'deductions_cents' => Money::toCents((string) ($inv['deductions'] ?? 0)), 'subtotal_cents' => $subtotal, 'tax_percent' => '0.00', 'tax_cents' => 0, 'total_cents' => $subtotal,
                    'terms' => $inv['terms'] ?? null, 'emailed_at' => $inv['issued_on'], 'exchange_rate' => $rate, 'for_month' => $inv['period'] ?? null,
                    'show_quantity' => collect($lines)->contains(fn ($l) => (float) $l['qty'] != 1.0),
                    'lines_snapshot' => array_map(fn ($l) => ['description' => $l['description'], 'quantity' => number_format((float) $l['qty'], 2, '.', ''), 'unit_price_cents' => $l['unit_cents'], 'amount_cents' => $l['cents'], 'project_id' => $l['project_id']], $lines),
                ]);
                foreach ($lines as $l) {
                    $period = $l['period'] ?? $inv['period'];
                    // one line per subscription and period (DB unique): a second one for the same month stays unlinked
                    $link = $l['charge_id'] && ! BillableLine::where('recurring_charge_id', $l['charge_id'])->where('period', $period)->exists();
                    BillableLine::create([
                        'client_id' => $cid, 'project_id' => $l['project_id'], 'invoice_id' => $invoice->id, 'description' => $l['description'],
                        'recurring_charge_id' => $link ? $l['charge_id'] : null, 'period' => $link ? $period : null,
                        'quantity' => $l['qty'], 'unit_price_cents' => $l['unit_cents'], 'amount_cents' => $l['cents'],
                        'pass_through' => (bool) ($l['pass_through'] ?? false), 'exchange_rate' => $rate,
                    ]);
                }
            });
            $n['invoices']++;
        }

        $seen = []; // same-day transfers of the same amount are real (e.g. 408 + 408): the Nth one is new only if fewer than N exist
        foreach ($data['payments'] ?? [] as $p) {
            $cid = $clients[$p['client']] ?? null;
            $cents = Money::toCents((string) $p['amount']);
            $key = "$cid|{$p['paid_on']}|$cents";
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            if (! $cid || Payment::where('client_id', $cid)->whereDate('paid_on', $p['paid_on'])->where('amount_cents', $cents)->count() >= $seen[$key]) {
                $n['skipped']++;

                continue;
            }
            Payment::create([
                'client_id' => $cid, 'amount_cents' => $cents, 'paid_on' => $p['paid_on'], 'type' => PaymentType::Maintenance,
                'method' => $p['method'] ?? null, 'notes' => $p['notes'] ?? null, 'currency' => $currencies[$p['client']] ?? 'USD', 'deductions_cents' => Money::toCents((string) ($p['deductions'] ?? 0)), 'documents_visible_to_client' => false,
                // the notes say which month it paid for: "...; for Jan 2024" ("for Mar or Apr 2025" takes the first)
                'for_month' => preg_match('/for (\w{3})(?: or \w{3})? (\d{4})/', $p['notes'] ?? '', $m) ? Carbon::parse("1 $m[1] $m[2]")->format('Y-m') : null,
                // the rate and INR actually received, as printed on the transfer receipt
                'exchange_rate' => $p['exchange_rate'] ?? null,
                'local_amount_cents' => isset($p['local_amount']) ? Money::toCents((string) $p['local_amount']) : null,
                'local_currency' => $p['local_currency'] ?? null,
            ]);
            $n['payments']++;
        }

        // money paid out (developer fees etc.), each fully paid on the day; admin only
        $n['expenses'] = 0;
        foreach ($data['expenses'] ?? [] as $e) {
            $cid = isset($e['client']) ? ($clients[$e['client']] ?? null) : null;
            $cents = Money::toCents((string) $e['amount']);
            if (Expense::where('description', $e['description'])->whereDate('incurred_on', $e['paid_on'])->where('amount_cents', $cents)->exists()) {
                $n['skipped']++;

                continue;
            }
            $expense = Expense::create([
                'expense_category_id' => ExpenseCategory::firstOrCreate(['name' => $e['category']])->id, 'description' => $e['description'], 'payee' => $e['payee'] ?? null, 'currency' => $e['currency'] ?? 'USD',
                'amount_cents' => $cents, 'exchange_rate' => $e['exchange_rate'] ?? null, 'incurred_on' => $e['paid_on'], 'client_id' => $cid, 'project_id' => $cid ? $project($cid, $e['project'] ?? null) : null, 'notes' => $e['notes'] ?? null,
            ]);
            $expense->payments()->create([
                'paid_on' => $e['paid_on'], 'amount_cents' => $cents, 'method' => $e['method'] ?? null, 'exchange_rate' => $e['exchange_rate'] ?? null,
                'local_amount_cents' => isset($e['local_amount']) ? Money::toCents((string) $e['local_amount']) : null, 'local_currency' => $e['local_currency'] ?? null,
            ]);
            $n['expenses']++;
        }

        $this->command?->info("History: {$n['subscriptions']} subscriptions, {$n['invoices']} invoices, {$n['payments']} payments, {$n['expenses']} expenses created; {$n['skipped']} skipped.");
    }
}
