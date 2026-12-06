<?php

namespace Keepsuit\Liquid\Compiler;

use Keepsuit\Liquid\Contracts\CanBeExported;

/** Encodes reconstructable PHP values and rejects unsafe value graphs. @internal */
final class ValueEncoder
{
    /** @var array<string, true> */
    private array $arrayReferences = [];

    public function encode(mixed $value, CompilerContext $context): string
    {
        if ($value instanceof CanBeExported && ($exported = $value->export($context)) !== null) {
            return $exported;
        }

        if ($value instanceof \UnitEnum) {
            return var_export($value, true);
        }

        if (is_string($value)) {
            return $this->writeExpressionString($value);
        }

        if (is_array($value)) {
            return $this->encodeArray($value, $context, cached: false);
        }

        if (is_object($value)) {
            return $this->writeSerializedObject($value);
        }

        if (is_resource($value)) {
            throw new \RuntimeException('Unable to safely encode a compiler value containing a resource.');
        }

        return var_export($value, true);
    }

    private function writeSerializedObject(object $value): string
    {
        // Keep generated artifacts independent from Symfony's object exporter.
        $this->assertNoResources($value);

        try {
            $serialized = serialize($value);
        } catch (\Throwable $exception) {
            throw new \RuntimeException('Unable to safely encode a compiler value.', previous: $exception);
        }

        return '\\unserialize('.$this->writeExpressionString($serialized).')';
    }

    /**
     * @param  array<int,true>  $seenObjects
     * @param  array<string,true>  $seenReferences
     */
    private function assertNoResources(mixed $value, array &$seenObjects = [], array &$seenReferences = []): void
    {
        if (is_resource($value)) {
            throw new \RuntimeException('Unable to safely encode a compiler value containing a resource.');
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $reference = \ReflectionReference::fromArrayElement($value, $key);
                if ($reference !== null) {
                    $referenceId = $reference->getId();
                    if (isset($seenReferences[$referenceId])) {
                        continue;
                    }
                    $seenReferences[$referenceId] = true;
                }
                $this->assertNoResources($item, $seenObjects, $seenReferences);
            }

            return;
        }

        if (! is_object($value)) {
            return;
        }

        $objectId = spl_object_id($value);
        if (isset($seenObjects[$objectId])) {
            return;
        }

        $seenObjects[$objectId] = true;
        // Casting includes inherited private state once, omits static and
        // uninitialized properties, and preserves array reference identities.
        $this->assertNoResources((array) $value, $seenObjects, $seenReferences);
    }

    /** @param array<array-key, mixed> $value */
    public function encodeArray(array $value, CompilerContext $context, bool $cached): string
    {
        $entries = [];
        $isList = array_is_list($value);

        foreach ($value as $key => $item) {
            $reference = \ReflectionReference::fromArrayElement($value, $key);
            $referenceId = $reference?->getId();
            if ($referenceId !== null) {
                if (isset($this->arrayReferences[$referenceId])) {
                    throw new \RuntimeException('Unable to safely encode a recursive compiler array.');
                }
                $this->arrayReferences[$referenceId] = true;
            }

            try {
                $entries[] = ($isList ? '' : $context->writeValue($key).' => ').($cached
                    ? $context->writeCachedValue($item)
                    : $context->writeValue($item));
            } finally {
                if ($referenceId !== null) {
                    unset($this->arrayReferences[$referenceId]);
                }
            }
        }

        return '['.implode(', ', $entries).']';
    }

    public static function literal(string $value): string
    {
        $value = strtr($value, [
            '\\' => '\\\\',
            '"' => '\\"',
            '$' => '\\$',
            "\n" => '\\n',
            "\r" => '\\r',
            "\t" => '\\t',
            "\v" => '\\v',
            "\e" => '\\e',
            "\f" => '\\f',
        ]);

        $value = preg_replace_callback(
            '/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F\\x7F]/',
            static fn (array $match): string => sprintf('\\x%02X', ord($match[0])),
            $value,
        );

        assert($value !== null);

        return '"'.$value.'"';
    }

    private function writeExpressionString(string $value): string
    {
        if (preg_match('/[\\x00-\\x1F\\x7F]/', $value) === 1) {
            return self::literal($value);
        }

        return "'".str_replace(
            ['\\', "'"],
            ['\\\\', "\\'"],
            $value,
        )."'";
    }
}
