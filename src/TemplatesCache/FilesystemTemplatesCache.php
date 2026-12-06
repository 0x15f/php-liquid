<?php

namespace Keepsuit\Liquid\TemplatesCache;

use Keepsuit\Liquid\Template;

abstract class FilesystemTemplatesCache extends MemoryTemplatesCache
{
    public function __construct(
        protected string $cachePath,
        protected bool $keepInMemory = true,
    ) {
        $this->ensureCacheDirectoryExists();
    }

    public function set(string $name, Template $template): void
    {
        $this->saveCompiledTemplate($this->getCompiledPath($name), $template);

        if ($this->keepInMemory) {
            parent::set($name, $template);
        }
    }

    public function get(string $name): ?Template
    {
        if ($this->keepInMemory && $template = parent::get($name)) {
            return $template;
        }

        if (! $this->has($name)) {
            return null;
        }

        $template = $this->loadCompiledTemplate($this->getCompiledPath($name));

        if ($this->keepInMemory && $template !== null) {
            parent::set($name, $template);
        }

        return $template;
    }

    public function has(string $name): bool
    {
        return file_exists($this->getCompiledPath($name));
    }

    public function remove(string $name): void
    {
        $this->removeFile($this->getCompiledPath($name));

        if ($this->keepInMemory) {
            parent::remove($name);
        }
    }

    public function clear(): void
    {
        if ($this->keepInMemory) {
            parent::clear();
        }

        $files = new \FilesystemIterator($this->cachePath);

        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo) {
                $this->removeFile($file->getPathname());
            }
        }
    }

    private function removeFile(string $path): void
    {
        if (! file_exists($path) && ! is_link($path)) {
            return;
        }

        set_error_handler(static fn (): bool => true);
        try {
            $removed = unlink($path);
        } finally {
            restore_error_handler();
        }

        clearstatcache(true, $path);
        if (! $removed && (file_exists($path) || is_link($path))) {
            throw new \RuntimeException(sprintf('Unable to remove template cache artifact: %s', $path));
        }
    }

    protected function getCompiledPath(string $name): string
    {
        return $this->cachePath.'/'.hash('sha256', $name);
    }

    protected function ensureCacheDirectoryExists(): void
    {
        if (! is_dir($this->cachePath) && ! @mkdir($this->cachePath, 0755, true) && ! is_dir($this->cachePath)) {
            throw new \RuntimeException('Unable to create the template cache directory.');
        }
    }

    abstract protected function saveCompiledTemplate(string $compiledPath, Template $template): void;

    abstract protected function loadCompiledTemplate(string $compiledPath): ?Template;
}
