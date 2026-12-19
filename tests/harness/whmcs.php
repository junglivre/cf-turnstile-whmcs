<?php
/**
 * Minimal stand-ins for the parts of WHMCS the module touches. Test harness only.
 * Settings come from the JSON file in $CFTS_SETTINGS (default: demo-settings.json, Cloudflare's testing keys);
 * keys starting with "_" feed other tables. Logs go to the files in $CFTS_ACTIVITY and friends (default: temp dir).
 */

namespace WHMCS\Database {
    class Capsule
    {
        public static function table(string $table): \CfTurnstileTest\Query
        {
            return new \CfTurnstileTest\Query($table);
        }
    }
}

namespace CfTurnstileTest {
    final class Query
    {
        private $table;
        private $wheres = [];
        private $descending = false;
        private $limit = 0;

        public function __construct(string $table)
        {
            $this->table = $table;
        }

        public function where(string $column, $operator, $value = null): self
        {
            if (func_num_args() === 2) {
                $value = $operator;
                $operator = '=';
            }
            $this->wheres[] = [$column, strtolower((string) $operator), $value];

            return $this;
        }

        public function whereIn(string $column, array $values): self
        {
            $this->wheres[] = [$column, 'in', $values];

            return $this;
        }

        public function orderBy(string $column, string $direction = 'asc'): self
        {
            $this->descending = strtolower($direction) === 'desc';

            return $this;
        }

        public function limit(int $limit): self
        {
            $this->limit = $limit;

            return $this;
        }

        public function get(array $columns = []): array
        {
            $rows = array_values(array_filter($this->rows(), [$this, 'matches']));
            if ($this->descending) {
                $rows = array_reverse($rows);
            }
            if ($this->limit > 0) {
                $rows = array_slice($rows, 0, $this->limit);
            }

            return array_map(function (array $row) {
                return (object) $row;
            }, $rows);
        }

        public function value(string $column)
        {
            $rows = $this->get();

            return $rows ? ($rows[0]->$column ?? null) : null;
        }

        private function matches(array $row): bool
        {
            foreach ($this->wheres as [$column, $operator, $value]) {
                $actual = (string) ($row[$column] ?? '');
                if ($operator === 'in' && !in_array($actual, $value, true)) {
                    return false;
                }
                if ($operator === 'like' && strpos($actual, rtrim((string) $value, '%')) !== 0) {
                    return false;
                }
                if ($operator === '=' && $actual !== (string) $value) {
                    return false;
                }
            }

            return true;
        }

        private function rows(): array
        {
            $file = (string) getenv('CFTS_SETTINGS');
            $settings = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];

            switch ($this->table) {
                case 'tbladdonmodules':
                    $rows = [];
                    foreach ($settings as $setting => $value) {
                        if ($setting[0] !== '_') {
                            $rows[] = ['module' => 'cf_turnstile', 'setting' => $setting, 'value' => (string) $value];
                        }
                    }

                    return $rows;
                case 'tblconfiguration':
                    return [['setting' => 'CaptchaSetting', 'value' => (string) ($settings['_native_captcha'] ?? '')]];
                case 'tblactivitylog':
                    $log = (string) getenv('CFTS_ACTIVITY');
                    $rows = [];
                    foreach (is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [] as $i => $line) {
                        $rows[] = ['id' => $i + 1] + (json_decode($line, true) ?: []);
                    }

                    return $rows;
            }

            return [];
        }
    }
}

namespace {
    foreach ([
        'CFTS_SETTINGS'   => __DIR__ . '/demo-settings.json',
        'CFTS_ACTIVITY'   => sys_get_temp_dir() . '/cf-turnstile-activity.log',
        'CFTS_MODULELOG'  => sys_get_temp_dir() . '/cf-turnstile-module.log',
    ] as $cftsVar => $cftsDefault) {
        if (getenv($cftsVar) === false || getenv($cftsVar) === '') {
            putenv("{$cftsVar}={$cftsDefault}");
        }
    }

    $GLOBALS['cfts_hooks'] = [];

    function add_hook(string $name, int $priority, callable $callback): void
    {
        $GLOBALS['cfts_hooks'][$name][] = $callback;
    }

    /** Runs a hook point like WHMCS does, keeping the non-empty returns. */
    function cfts_run_hook(string $name, array $vars): array
    {
        $out = [];
        foreach ($GLOBALS['cfts_hooks'][$name] ?? [] as $callback) {
            $result = $callback($vars);
            if ($result !== null && $result !== '' && $result !== []) {
                $out[] = $result;
            }
        }

        return $out;
    }

    function logActivity(string $description): void
    {
        $row = ['date' => date('Y-m-d H:i:s'), 'description' => $description, 'ipaddr' => $_SERVER['REMOTE_ADDR'] ?? ''];
        file_put_contents((string) getenv('CFTS_ACTIVITY'), json_encode($row) . "\n", FILE_APPEND);
    }

    function logModuleCall($module, $action, $request, $response, $processed = null, $replace = []): void
    {
        file_put_contents((string) getenv('CFTS_MODULELOG'), json_encode([$module, $action, $replace]) . "\n", FILE_APPEND);
    }

    function generate_token(string $type = 'plain'): string
    {
        return $type === 'form' ? '<input type="hidden" name="token" value="test-csrf">' : 'test-csrf';
    }

    function check_token(string $scope = ''): void
    {
        if (($_POST['token'] ?? '') !== 'test-csrf') {
            http_response_code(403);
            exit('Invalid CSRF Protection Token');
        }
    }
}
