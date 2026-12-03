<?php

namespace Jovian\Engines\OpenGL;

use Surface\Gpu\PassSpec;
use Surface\Contracts\Gpu\CopyPass;
use Surface\Contracts\Gpu\Commands;
use Surface\Contracts\Gpu\RenderPass;

/** A batch on one OpenGL context. A pass runs at its end(); submit() flushes the context. */
class OpenGLCommands implements Commands
{
    public function __construct(protected readonly OpenGLDevice $device) {}

    public function render(PassSpec $spec): RenderPass
    {
        foreach ([$spec->color, $spec->resolve, $spec->stencil] as $texture) {
            if (! is_null($texture)) {
                $this->device->mine($texture);
            }
        }

        return new OpenGLRenderPass($this->device, $spec);
    }

    public function copy(): CopyPass
    {
        return new OpenGLCopyPass($this->device);
    }

    public function submit(): void
    {
        $this->device->context->current(fn () => glFlush());
    }
}
