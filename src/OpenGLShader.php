<?php

namespace Jovian\Engines\OpenGL;

use Surface\Gpu\ShaderCode;
use Surface\Contracts\Gpu\Shader;

/** An OpenGL shader object compiled from a stage's GLSL. */
class OpenGLShader implements Shader
{
    protected bool $released = false;

    public function __construct(
        public readonly OpenGLDevice $device,
        public readonly int $name,
        public readonly ShaderCode $code,
    ) {}

    public function release(): void
    {
        if ($this->released || ! $this->device->context->alive()) {
            return;
        }
        $this->released = true;
        $this->device->context->current(fn () => glDeleteShader($this->name));
    }
}
