<?php

declare(strict_types=1);

namespace NeoPHP\Component\Container\Cache;

use Throwable;

class BuildPlanCache
{
    private array $plans = [];

    private array $checked = [];

    private bool $dirty = false;

    public function __construct(
        private string $file,
        private bool $debug = false,
    ) {
        $plans = is_file($file) ? @include $file : null;
        $this->plans = is_array($plans) ? $plans : [];
    }

    public function getFile(): string
    {
        return $this->file;
    }

    public function get(string $class): ?array
    {
        $plan = $this->plans[$class] ?? null;

        if ($plan === null || !$this->debug || isset($this->checked[$class])) {
            return $plan;
        }

        foreach ((array) ($plan['resources'] ?? []) as $file => $time) {
            if (@filemtime((string) $file) !== $time) {
                unset($this->plans[$class]);
                $this->dirty = true;

                return null;
            }
        }

        $this->checked[$class] = true;

        return $plan;
    }

    public function set(string $class, array $plan): void
    {
        $this->plans[$class] = $plan;
        $this->checked[$class] = true;
        $this->dirty = true;
    }

    public function save(): void
    {
        if (!$this->dirty) {
            return;
        }

        $this->dirty = false;
        $directory = dirname($this->file);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return;
        }

        $temporary = $this->file . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if (@file_put_contents($temporary, '<?php return ' . var_export($this->plans, true) . ";\n") === false || !@rename($temporary, $this->file)) {
            @unlink($temporary);

            return;
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->file, true);
        }
    }

    public function __destruct()
    {
        try {
            $this->save();
        } catch (Throwable) {}
    }

}