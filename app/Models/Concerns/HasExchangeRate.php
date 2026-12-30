<?php

namespace App\Models\Concerns;

/** مستند بعملة قد تكون أجنبية: الدفاتر بالجنيه، والسعر = كم جنيهاً للوحدة الواحدة. */
trait HasExchangeRate
{
    public function initializeHasExchangeRate(): void
    {
        $this->mergeFillable(['exchange_rate']);
        $this->mergeCasts(['exchange_rate' => 'decimal:6']);
    }

    public static function bootHasExchangeRate(): void
    {
        static::saving(function ($document) {
            if (! $document->exists || $document->isDirty(['currency', 'exchange_rate'])) {
                $foreign = ($document->currency ?: 'EGP') !== 'EGP';
                $document->exchange_rate = $foreign && (float) $document->exchange_rate > 0 ? $document->exchange_rate : 1;
            }
        });
    }

    /** السعر إلزامي للعملة الأجنبية فقط. */
    public static function exchangeRateRules(): array
    {
        return ['exclude_if:currency,EGP', 'required', 'numeric', 'gt:0', 'max:99999'];
    }

    public function rate(): float
    {
        return (float) ($this->exchange_rate ?? 1);
    }

    public function toEgp(mixed $amount): float
    {
        return round((float) $amount * $this->rate(), 2);
    }
}
