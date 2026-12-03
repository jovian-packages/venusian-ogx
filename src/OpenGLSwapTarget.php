<?php

namespace Jovian\Engines\OpenGL;

use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * A lent OpenGL context and what it draws to. A texture is copied into the context's back buffer, flipped once
 * because a window's first row is OpenGL's last, and shown. A context with no drawable has no image to give.
 */
class OpenGLSwapTarget implements SwapTarget
{
    public function __construct(protected readonly OpenGLDevice $device) {}

    public function device(): Device
    {
        return $this->device;
    }

    /** Both formats of color are stored as RGBA8. */
    public function format(): TextureFormat
    {
        return TextureFormat::RGBA8;
    }

    /**
     * On Linux the drawable's height comes from the lent surface, and the texture's first row is copied to its top. On
     * macOS no bound call answers a lent CGL context's drawable size, so a context with an image to give is refused
     * until that question is settled.
     */
    public function present(Texture $texture): bool
    {
        if (! $texture instanceof OpenGLTexture || $texture->device !== $this->device) {
            throw GpuException::anotherDevice();
        }
        if ($texture->format() !== $this->format()) {
            throw GpuException::formatNotPresented($texture->format(), $this->format());
        }
        if ($texture->renderbuffer) {
            throw new GpuException('A multisampled texture is not presented; resolve it into one that is.');
        }

        return $this->device->context->current(function () use ($texture): bool {
            glBindFramebuffer(GL_DRAW_FRAMEBUFFER, 0);
            if (glCheckFramebufferStatus(GL_DRAW_FRAMEBUFFER) === GL_FRAMEBUFFER_UNDEFINED) {
                return false;
            }
            $context = $this->device->context;
            if (! $context instanceof OpenGLEglContext || is_null($context->draw)) {
                throw new GpuException('A lent CGL context\'s drawable has no size OpenGL answers, so whether the texture\'s first row reaches its top is not settled; nothing is presented.');
            }
            $height = null;
            if (! eglQuerySurface($context->display, $context->draw, EGL_HEIGHT, $height)) {
                throw new GpuException('EGL answered no height for the lent surface: error '.eglGetError().'.');
            }
            [$width, $rows] = $texture->size();
            $framebuffer = $this->device->framebuffer($texture, GL_READ_FRAMEBUFFER);
            glBindFramebuffer(GL_DRAW_FRAMEBUFFER, 0);
            glDrawBuffers(1, [GL_BACK]);
            glDisable(GL_SCISSOR_TEST);
            glBlitFramebuffer(0, 0, $width, $rows, 0, $height, $width, $height - $rows, GL_COLOR_BUFFER_BIT, GL_NEAREST);
            glBindFramebuffer(GL_READ_FRAMEBUFFER, 0);
            glDeleteFramebuffers(1, [$framebuffer]);
            $error = glGetError();
            if ($error !== GL_NO_ERROR) {
                throw new GpuException(sprintf('OpenGL did not copy the texture into the window: error 0x%04X.', $error));
            }
            if (! eglSwapBuffers($context->display, $context->draw)) {
                throw new GpuException('EGL did not show the window\'s image: error '.eglGetError().'.');
            }

            return true;
        });
    }

    /** The context is the lender's: nothing of it is released here. */
    public function release(): void {}
}
