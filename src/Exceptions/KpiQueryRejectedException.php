<?php

namespace Concept24\NovaAiReport\Exceptions;

use RuntimeException;

class KpiQueryRejectedException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $query = '')
    {
        parent::__construct("Query rejected: {$reason}");
    }
}
