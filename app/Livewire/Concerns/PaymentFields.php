<?php

namespace App\Livewire\Concerns;

use App\Enums\PaymentType;
use App\Models\Client;
use App\Models\Currency;
use App\Services\ExchangeRates;
use App\Services\LocalCurrency;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Fields, validation and money math shared by the payment create and edit form.
 * A payment is amount + currency + rate + local amount; the amount is in the selected currency.
 */
trait PaymentFields
{
    public ?int $client_id = null;
    public ?int $project_id = null;
    public string $amount = '';
    public string $deductions = '';
    public string $currency = '';
    public string $paid_on = '';
    public string $for_month = '';
    public string $type = 'project';
    public string $method = '';
    public string $notes = '';
    public string $exchange_rate = '';
    public bool $documents_visible_to_client = false;

    public function updatedClientId(): void
    {
        $this->reset('project_id');
        $client = $this->client_id ? Client::find($this->client_id) : null;
        $this->currency = $client ? strtoupper($client->currency) : '';
        $this->exchange_rate = $client ? self::tidy(LocalCurrency::rateFor($client->currency)) : '';
        if ($this->for_month === '' && $client) { // the month of the latest invoice it most likely pays
            $this->for_month = (string) $client->invoices()->where('status', 'sent')->whereNotNull('for_month')->latest('issued_on')->latest('id')->value('for_month');
        }
    }

    public function updatedCurrency(): void
    {
        $this->exchange_rate = $this->currency !== '' ? self::tidy(LocalCurrency::rateFor($this->currency)) : '';
    }

    /** 83.500000 -> 83.5, 1 stays 1, null -> empty. */
    private static function tidy(?string $r): string
    {
        return $r === null ? '' : (str_contains($r, '.') ? rtrim(rtrim($r, '0'), '.') : $r);
    }

    private function rateRules(): array
    {
        return ['bail', 'required', 'string', fn ($a, $v, $fail) => Money::isValidRate((string) $v) || $fail('Enter a positive rate with up to 6 decimals (max 999999.999999).')];
    }

    /** Every active currency in the system, plus the local one and the client's own. */
    private function currencyOptions(?Client $client): array
    {
        return collect([LocalCurrency::code(), $client ? strtoupper($client->currency) : null])
            ->merge(Currency::active()->pluck('code'))
            ->filter()->unique()->sort()->values()->all();
    }

    private function effectiveCurrency(?Client $client): string
    {
        return strtoupper($this->currency !== '' ? $this->currency : ($client?->currency ?? ''));
    }

    /** Validate the form and return the data plus the computed money columns. */
    private function validatedPayment(): array
    {
        $client = $this->client_id ? Client::find($this->client_id) : null;
        $cur = $this->effectiveCurrency($client);
        $local = LocalCurrency::code();
        $data = $this->validate([
            'client_id' => 'required|exists:clients,id',
            'currency' => ['nullable', Rule::in($client ? $this->currencyOptions($client) : [])],
            'exchange_rate' => $client && $cur !== $local ? $this->rateRules() : 'nullable',
            'project_id' => ['nullable', Rule::exists('projects', 'id')->where('client_id', $this->client_id)],
            'amount' => ['bail', 'required', 'regex:/^\d{1,7}(\.\d{1,2})?$/', fn ($a, $v, $fail) => Money::toCents($v) > 0 || $fail('The amount must be greater than zero.')],
            'deductions' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/', fn ($a, $v, $fail) => Money::toCents((string) $v) <= Money::toCents((string) $this->amount) || $fail('TDS and deductions cannot be more than the amount.')],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'for_month' => ['nullable', 'date_format:Y-m'],
            'type' => ['required', new Enum(PaymentType::class)],
            'method' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'documents_visible_to_client' => 'boolean',
        ]);

        $rate = $cur === $local ? '1' : $data['exchange_rate'];
        $cents = Money::toCents($data['amount']);

        return [
            'client_id' => $data['client_id'], 'project_id' => $data['project_id'] ?: null,
            'amount_cents' => $cents, 'deductions_cents' => Money::toCents((string) ($data['deductions'] ?: 0)), 'currency' => $cur,
            'exchange_rate' => $rate, 'local_amount_cents' => Money::convert($cents, $rate), 'local_currency' => $local,
            'paid_on' => $data['paid_on'], 'for_month' => $data['for_month'] ?: null, 'type' => $data['type'],
            'method' => $data['method'] ?: null, 'notes' => $data['notes'] ?: null,
            'documents_visible_to_client' => (bool) $data['documents_visible_to_client'],
        ];
    }

    /** Live "≈ local" hint for the form; null when the inputs are not valid yet or the currency is local. */
    private function paymentPreview(?Client $client): ?string
    {
        $cur = $this->effectiveCurrency($client);
        if (! $client || $cur === LocalCurrency::code() || ! preg_match('/\A\d{1,7}(\.\d{1,2})?\z/', $this->amount) || ! Money::isValidRate($this->exchange_rate)) {
            return null;
        }

        return Money::format(Money::convert(Money::toCents($this->amount), $this->exchange_rate), LocalCurrency::code());
    }
}
