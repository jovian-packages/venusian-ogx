<?php

namespace Jovian\Engines\OpenGL;

use Surface\Contracts\Gpu\Sampler;

/** An OpenGL sampler object. */
class OpenGLSampler implements Sampler
{
    protected bool $released = false;

    public function __construct(
        public readonly OpenGLDevice $device,
        public readonly int $name,
    ) {}

    public function release(): void
    {
        if ($this->released || ! $this->device->context->alive()) {
            return;
        }
        $this->released = true;
        $this->device->context->current(fn () => glDeleteSamplers(1, [$this->name]));
    }
}
