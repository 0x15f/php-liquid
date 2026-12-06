<?php

namespace Keepsuit\Liquid\Support;

/** Publishes complete artifacts on the destination filesystem. @internal */
final class AtomicFileWriter
{
    public static function write(string $compiledPath, string $source): void
    {
        $directory = dirname($compiledPath);

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException(sprintf('Unable to create compiled template directory: %s', $directory));
        }

        $temporaryPath = $directory.'/.'.basename($compiledPath).'.tmp-'.bin2hex(random_bytes(8));

        try {
            $bytesWritten = file_put_contents($temporaryPath, $source);

            if ($bytesWritten !== strlen($source)) {
                throw new \RuntimeException(sprintf('Unable to write compiled template artifact: %s', $compiledPath));
            }

            self::publishArtifact($temporaryPath, $compiledPath);
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private static function publishArtifact(string $temporaryPath, string $compiledPath): void
    {
        set_error_handler(static fn (): bool => true);

        try {
            $published = rename($temporaryPath, $compiledPath);
        } finally {
            restore_error_handler();
        }

        if (! $published) {
            throw new \RuntimeException(sprintf('Unable to publish compiled template artifact: %s', $compiledPath));
        }
    }
}
