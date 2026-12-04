<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Regresión: una segunda clave 'security' en config/auditor.php pisaba las reglas de red
 * (max_html_bytes quedaba en null y el worker guardaba page.html vacío).
 */
class AuditorConfigTest extends TestCase
{
    public function test_network_security_settings_are_present(): void
    {
        $this->assertGreaterThan(0, (int) config('auditor.security.max_html_bytes'));
        $this->assertNotEmpty(config('auditor.security.user_agent'));
        $this->assertGreaterThan(0, (int) config('auditor.security.http_timeout'));
        $this->assertGreaterThan(0, (int) config('auditor.security.max_redirects'));
        $this->assertSame([80, 443], config('auditor.security.allowed_ports'));
    }

    public function test_security_analysis_settings_are_separate(): void
    {
        $this->assertIsArray(config('auditor.security_analysis.penalties'));
        $this->assertNull(config('auditor.security.penalties'));
    }

    public function test_config_file_has_no_duplicate_top_level_keys(): void
    {
        $source = file_get_contents(config_path('auditor.php'));
        preg_match_all("/^    '([a-z_]+)' =>/m", $source, $m);
        $duplicates = array_keys(array_filter(array_count_values($m[1]), fn ($n) => $n > 1));

        $this->assertSame([], $duplicates);
    }
}
