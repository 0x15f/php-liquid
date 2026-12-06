<?php

namespace Keepsuit\Liquid\Tests\Stubs;

use Keepsuit\Liquid\Drop;

class ContextDrop extends Drop
{
    public function scopes(): int
    {
        return count(invade($this->context)->scopes);
    }

    public function scopesAsArray(): array
    {
        return range(1, count(invade($this->context)->scopes));
    }

    public function loopPos(): ?int
    {
        $position = $this->context->get('forloop.index');
        if ($position === null || is_int($position)) {
            return $position;
        }

        throw new \UnexpectedValueException('Expected an integer forloop.index.');
    }

    protected function liquidMethodMissing(string $name): mixed
    {
        return $this->context->get($name);
    }
}
