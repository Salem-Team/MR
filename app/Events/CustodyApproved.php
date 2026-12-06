<?php

namespace App\Events;

use App\Models\Custody;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CustodyApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Custody $custody
    ) {}
}
