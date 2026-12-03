<?php

namespace Jovian\Engines\OpenGL;

/**
 * The pixel-pack buffer a read copied a texture into, mapped for reading. The PixelMemory read() answers owns it: the
 * mapping is undone and the buffer deleted when that memory goes, while its context still exists.
 */
class OpenGLReadMemory
{
    public function __construct(
        protected readonly OpenGLDevice $device,
        protected readonly int $buffer,
    ) {}

    public function __destruct()
    {
        if (! $this->device->context->alive()) {
            return;
        }
        $this->device->context->current(function (): void {
            glBindBuffer(GL_PIXEL_PACK_BUFFER, $this->buffer);
            glUnmapBuffer(GL_PIXEL_PACK_BUFFER);
            glBindBuffer(GL_PIXEL_PACK_BUFFER, 0);
            glDeleteBuffers(1, [$this->buffer]);
        });
    }
}
