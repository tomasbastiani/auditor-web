<?php

namespace App\Services\Audit;

use RuntimeException;

/** Falla esperable de una auditoría con mensaje entendible para el usuario. */
class AuditFailure extends RuntimeException
{
}
