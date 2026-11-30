<?php

namespace App\Services\Analyzers;

use App\Services\Audit\AuditContext;

interface Analyzer
{
    /** Analiza lo medido de forma determinista. */
    public function analyze(AuditContext $ctx): AnalyzerResult;
}
