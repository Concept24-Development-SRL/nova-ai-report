<?php

namespace Concept24\NovaAiReport\Services;

use Concept24\NovaAiReport\Exceptions\KpiQueryRejectedException;

class KpiQuerySanitizer
{
    /**
     * Column name patterns that contain payment card or sensitive credential data.
     * Values in matching columns are replaced with '***' in query results.
     *
     * @var list<string>
     */
    private const SENSITIVE_COLUMN_PATTERNS = [
        '/\bcard_number\b/i',
        '/\bcard_no\b/i',
        '/\bcard_pan\b/i',
        '/\bpan\b/i',
        '/\bcvv\b/i',
        '/\bcvc\b/i',
        '/\bcard_token\b/i',
        '/\bpayment_token\b/i',
        '/\bcard_expir/i',
        '/\bexpiry_date\b/i',
        '/\bcard_masked\b/i',
        '/\bcard_last4\b/i',
        '/\bcard_brand\b/i',
        '/\bcard_holder\b/i',
    ];

    /** @var list<string> */
    private const FORBIDDEN_KEYWORDS = [
        'INSERT', 'UPDATE', 'DELETE', 'DROP', 'TRUNCATE', 'ALTER', 'CREATE',
        'REPLACE', 'GRANT', 'REVOKE', 'RENAME', 'LOCK', 'UNLOCK', 'HANDLER',
        'CALL', 'EXEC', 'EXECUTE',
    ];

    /**
     * Patterns that exfiltrate data outside the DB or read system internals
     * unrelated to business data. NOT a table allowlist — full DB tables are
     * accessible (user setting).
     *
     * @var list<string>
     */
    private const FORBIDDEN_PATTERNS = [
        '/\binto\s+outfile\b/i',
        '/\binto\s+dumpfile\b/i',
        '/\bload_file\s*\(/i',
        '/@@/',
        '/\bmysql\./i',
        '/\bperformance_schema\b/i',
        '/\bsys\./i',
        '/\bload\s+data\b/i',
        '/\bload\s+xml\b/i',
        '/\bsleep\s*\(/i',
        '/\bbenchmark\s*\(/i',
        // Profilul clientului: legătura vizitator ↔ cont și profilurile pe persoană nu se interoghează liber (agregatul
        // se vede în fila „Interese” și prin unealta MCP, cu prag minim pe celulă).
        '/\bvisitor_identities\b/i',
        '/\bcustomer_profiles\b/i',
        '/\bcustomer_interests\b/i',
    ];

    public function validate(string $sql): void
    {
        $stripped = $this->stripStringLiterals($sql);

        // MySQL executes the body of `/*! ... */` comments: anything could hide there.
        if (str_contains($stripped, '/*!')) {
            throw new KpiQueryRejectedException('Executable comments (/*! ... */) are not allowed', $sql);
        }

        $stripped = $this->stripComments($stripped);

        // One statement only: a `;` is allowed only at the very end (SELECT 1; SET …, SELECT 1; DO SLEEP(10)).
        if (str_contains(rtrim($stripped, " ;\t\n\r"), ';')) {
            throw new KpiQueryRejectedException('Only one statement is allowed', $sql);
        }

        $trimmed   = ltrim($stripped);
        $firstWord = strtoupper(strtok($trimmed, " \t\n("));

        $allowedPrefixes = config('nova-ai-report.query_safety.allowed_prefixes', ['SELECT', 'WITH']);
        if (! in_array($firstWord, $allowedPrefixes, true)) {
            throw new KpiQueryRejectedException("Only {$allowedPrefixes[0]}/WITH allowed; got '{$firstWord}'", $sql);
        }

        foreach (self::FORBIDDEN_KEYWORDS as $kw) {
            if (preg_match('/\b'.$kw.'\b/i', $stripped)) {
                throw new KpiQueryRejectedException("Forbidden keyword: {$kw}", $sql);
            }
        }

        foreach (self::FORBIDDEN_PATTERNS as $pat) {
            if (preg_match($pat, $stripped)) {
                throw new KpiQueryRejectedException("Forbidden pattern matched: {$pat}", $sql);
            }
        }
        // Table allowlist removed — agent has read access to any table; mutations
        // are still blocked by the FORBIDDEN_KEYWORDS guard above.
    }

    public function ensureLimit(string $sql, int $maxRows): string
    {
        if (preg_match('/\blimit\s+(\d+)\b/i', $sql, $m)) {
            $existing = (int) $m[1];
            if ($existing > $maxRows) {
                return preg_replace('/\blimit\s+\d+\b/i', "LIMIT {$maxRows}", $sql, 1);
            }

            return $sql;
        }

        return rtrim($sql, " ;\t\n")." LIMIT {$maxRows}";
    }

    private function stripComments(string $sql): string
    {
        return preg_replace(['~/\*.*?\*/~s', '~(--\s|#)[^\n]*~'], ' ', $sql) ?? '';
    }

    private function stripStringLiterals(string $sql): string
    {
        return preg_replace(["/'(?:''|\\\\.|[^'\\\\])*'/", '/"(?:""|\\\\.|[^"\\\\])*"/'], '', $sql) ?? '';
    }

    /**
     * Replace values in sensitive columns (payment card data) with '***'.
     *
     * @param  list<array<string,mixed>>  $rows
     * @return list<array<string,mixed>>
     */
    public function maskSensitiveColumns(array $rows): array
    {
        if (empty($rows)) {
            return $rows;
        }

        $sensitiveKeys = [];
        foreach (array_keys($rows[0]) as $col) {
            foreach (self::SENSITIVE_COLUMN_PATTERNS as $pattern) {
                if (preg_match($pattern, $col)) {
                    $sensitiveKeys[] = $col;
                    break;
                }
            }
        }

        if (empty($sensitiveKeys)) {
            return $rows;
        }

        return array_map(function (array $row) use ($sensitiveKeys): array {
            foreach ($sensitiveKeys as $key) {
                $row[$key] = '***';
            }

            return $row;
        }, $rows);
    }

    /** @return list<string> */
    private function extractTables(string $sql): array
    {
        preg_match_all('/\b(?:from|join)\s+([a-zA-Z_][a-zA-Z0-9_]*)/i', $sql, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    /** @return list<string> */
    private function extractCteNames(string $sql): array
    {
        preg_match_all('/\bwith\s+([a-zA-Z_][a-zA-Z0-9_]*)\s+as\s*\(/i', $sql, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }
}
