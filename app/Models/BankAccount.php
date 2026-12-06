<?php

namespace App\Models;

/**
 * Alias for App\Models\Finance\BankAccount.
 * Reconciliations may store entity_type as "App\Models\BankAccount"; this class
 * allows Laravel's MorphTo to resolve that to the Finance BankAccount model.
 */
class BankAccount extends \App\Models\Finance\BankAccount {}
