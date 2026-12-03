<?php

namespace Jovian\Engines\OpenGL;

use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\CopyPass;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * Copies on one OpenGL context, each run when it is called: OpenGL reads the caller's bytes during the call. Pixels
 * are copied with the memory's stride as the row length, in pixels.
 */
class OpenGLCopyPass implements CopyPass
{
    public function __construct(protected readonly OpenGLDevice $device) {}

    public function upload(int $address, int $length, Buffer $into, int $offset = 0): void
    {
        if ($length % 4 !== 0 || $offset % 4 !== 0) {
            throw GpuException::uploadNotInFours($length, $offset);
        }
        $this->device->mine($into);
        /** @var OpenGLBuffer $into */
        $this->device->context->current(function () use ($address, $length, $into, $offset): void {
            glBindBuffer(GL_ARRAY_BUFFER, $into->name);
            glBufferSubData(GL_ARRAY_BUFFER, $offset, $length, $address);
            glBindBuffer(GL_ARRAY_BUFFER, 0);
            $error = glGetError();
            if ($error !== GL_NO_ERROR) {
                throw new GpuException(sprintf("OpenGL did not copy {$length} bytes at offset {$offset}: error 0x%04X.", $error));
            }
        });
    }

    public function pixels(PixelMemory $from, Texture $into, int $x = 0, int $y = 0): void
    {
        if ($from->stride % 4 !== 0) {
            throw GpuException::strideNotInPixels($from->stride);
        }
        $this->device->mine($into);
        /** @var OpenGLTexture $into */
        if (! $this->inOrder($into->format(), $from->format)) {
            throw GpuException::pixelsNotInOrder($from->format, $into->format());
        }
        if ($into->renderbuffer) {
            throw new GpuException('A stencil or multisampled texture takes no pixels.');
        }
        [$width, $height] = $into->size();
        if ($x < 0 || $y < 0 || $x + $from->width > $width || $y + $from->height > $height) {
            throw GpuException::pixelsDoNotFit($from->width, $from->height, $x, $y, $width, $height);
        }
        $order = $this->device->order($from->format);
        $this->device->context->current(function () use ($from, $into, $x, $y, $order): void {
            glBindBuffer(GL_PIXEL_UNPACK_BUFFER, 0);
            glBindTexture(GL_TEXTURE_2D, $into->name);
            glPixelStorei(GL_UNPACK_ALIGNMENT, 4);
            glPixelStorei(GL_UNPACK_ROW_LENGTH, intdiv($from->stride, 4));
            glTexSubImage2D(GL_TEXTURE_2D, 0, $x, $y, $from->width, $from->height, $order, GL_UNSIGNED_BYTE, $from->address);
            glPixelStorei(GL_UNPACK_ROW_LENGTH, 0);
            glBindTexture(GL_TEXTURE_2D, 0);
            $error = glGetError();
            if ($error !== GL_NO_ERROR) {
                throw new GpuException(sprintf('OpenGL did not copy the pixels: error 0x%04X.', $error));
            }
        });
    }

    public function end(): void {}

    /** Whether $memory is in the texture's own byte order, which is the one the device copies it in. */
    protected function inOrder(TextureFormat $texture, FormatSpec $memory): bool
    {
        $orders = match ($texture) {
            TextureFormat::RGBA8 => [FormatSpec::rgba8Premultiplied(), FormatSpec::rgba8Straight()],
            TextureFormat::BGRA8 => [FormatSpec::bgra8Premultiplied(), FormatSpec::bgra8Straight()],
            TextureFormat::DEPTH_STENCIL => [],
        };
        foreach ($orders as $order) {
            if ($order->equals($memory)) {
                return true;
            }
        }

        return false;
    }
}
