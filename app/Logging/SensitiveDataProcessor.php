<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Masks the values of sensitive keys in a log record's context and extra data.
 *
 * Matching is case-insensitive, ignores "-" vs "_", and applies at any depth
 * of nested arrays. Objects are left as-is (they are formatted later by the
 * formatter); callers must not pass objects that carry secrets.
 */
class SensitiveDataProcessor implements ProcessorInterface
{
    public const MASK = '[REDACTED]';

    /** @var array<string, true> */
    private array $keys = [];

    /**
     * @param  list<string>  $keys
     */
    public function __construct(array $keys)
    {
        foreach ($keys as $key) {
            $this->keys[self::normalize((string) $key)] = true;
        }
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            context: $this->redact($record->context),
            extra: $this->redact($record->extra),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && isset($this->keys[self::normalize($key)])) {
                $data[$key] = self::MASK;

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }

    private static function normalize(string $key): string
    {
        return str_replace('-', '_', strtolower(trim($key)));
    }
}
