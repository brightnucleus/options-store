<?php

declare(strict_types=1);

namespace BrightNucleus\OptionsStore\Test\TestClasses;

use BrightNucleus\OptionsStore\OptionRepository\AbstractOptionRepository;

final class RecordingRepository extends AbstractOptionRepository
{
    public array $stored = [];
    public bool $writable = true;
    public int $attempts = 0;

    protected function readOption(string $key, $fallback = null)
    {
        return $this->stored[$key] ?? $fallback;
    }

    protected function writeOption(string $key, $value): bool
    {
        ++$this->attempts;
        if (!$this->writable) {
            return false;
        }

        $this->stored[$key] = $value;
        return true;
    }
}
