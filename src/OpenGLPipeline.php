<?php

namespace Jovian\Engines\OpenGL;

use Surface\Gpu\PipelineSpec;
use Surface\Contracts\Gpu\Pipeline;

/** A linked OpenGL program, the vertex array it draws with, and the spec it was made for. */
class OpenGLPipeline implements Pipeline
{
    protected bool $released = false;

    public function __construct(
        public readonly OpenGLDevice $device,
        public readonly int $program,
        public readonly int $vertexArray,
        public readonly PipelineSpec $spec,
    ) {}

    public function release(): void
    {
        if ($this->released || ! $this->device->context->alive()) {
            return;
        }
        $this->released = true;
        $this->device->context->current(function (): void {
            glDeleteProgram($this->program);
            glDeleteVertexArrays(1, [$this->vertexArray]);
        });
    }
}
