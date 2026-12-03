<?php

namespace Jovian\Engines\OpenGL;

use Surface\Contracts\Gpu\Buffer;

/** An OpenGL buffer object in the card's memory. */
class OpenGLBuffer implements Buffer
{
    protected bool $released = false;

    public function __construct(
        public readonly OpenGLDevice $device,
        public readonly int $name,
        protected readonly int $length,
    ) {}

    public function length(): int
    {
        return $this->length;
    }

    public function release(): void
    {
        if ($this->released || ! $this->device->context->alive()) {
            return;
        }
        $this->released = true;
        $this->device->context->current(fn () => glDeleteBuffers(1, [$this->name]));
    }
}
