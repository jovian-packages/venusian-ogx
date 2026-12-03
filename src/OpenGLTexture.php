<?php

namespace Jovian\Engines\OpenGL;

use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * A texture the device made: an OpenGL texture when it is one sample of color, a renderbuffer when it is the packed
 * depth and stencil format or multisampled, since neither is sampled or read. Both formats of color are stored as
 * RGBA8; the byte order is the one pixels are copied in and read in.
 */
class OpenGLTexture implements Texture
{
    protected bool $released = false;

    public function __construct(
        public readonly OpenGLDevice $device,
        public readonly int $name,
        public readonly bool $renderbuffer,
        protected readonly TextureFormat $format,
        protected readonly int $width,
        protected readonly int $height,
        public readonly int $samples,
    ) {}

    public function size(): array
    {
        return [$this->width, $this->height];
    }

    public function format(): TextureFormat
    {
        return $this->format;
    }

    public function release(): void
    {
        if ($this->released || ! $this->device->context->alive()) {
            return;
        }
        $this->released = true;
        $this->device->context->current(fn () => $this->renderbuffer
            ? glDeleteRenderbuffers(1, [$this->name])
            : glDeleteTextures(1, [$this->name]));
    }
}
