<?php

namespace App\Actions\Fortify;

use App\Support\PasswordRules;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, \Illuminate\Contracts\Validation\Rule|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        return PasswordRules::requiredConfirmed();
    }
}
