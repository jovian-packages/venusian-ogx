<?php

namespace Jovian\Engines\OpenGL;

use Closure;
use EGLDisplay;
use EGLContext;
use EGLSurface;
use Surface\Contracts\Gpu\GpuException;

/**
 * An EGL context on Linux: an OpenGL ES 3.0 context of the driver's own on a surfaceless display, or one lent to it
 * with the display and the surfaces that were current with it.
 */
class OpenGLEglContext extends OpenGLContext
{
    public function __construct(
        public readonly EGLDisplay $display,
        public readonly EGLContext $context,
        public readonly ?EGLSurface $draw,
        public readonly ?EGLSurface $read,
        protected readonly bool $own,
    ) {}

    /**
     * An OpenGL ES 3.0 context on Mesa's surfaceless display, with no surface.
     *
     * @throws GpuException When EGL gives no display, config or context.
     */
    public static function make(): self
    {
        $display = eglGetPlatformDisplay(EGL_PLATFORM_SURFACELESS_MESA, null, null)
            ?? throw new GpuException('EGL gave no surfaceless display: error '.eglGetError().'.');
        $major = null;
        $minor = null;
        if (! eglInitialize($display, $major, $minor) || ! eglBindAPI(EGL_OPENGL_ES_API)) {
            throw new GpuException('EGL did not start OpenGL ES: error '.eglGetError().'.');
        }
        $configs = null;
        $count = null;
        if (! eglChooseConfig($display, [EGL_RENDERABLE_TYPE, EGL_OPENGL_ES3_BIT, EGL_NONE], $configs, 1, $count) || $count < 1) {
            throw new GpuException('EGL has no OpenGL ES 3 config: error '.eglGetError().'.');
        }
        $context = eglCreateContext($display, $configs[0], null, [EGL_CONTEXT_MAJOR_VERSION, 3, EGL_CONTEXT_MINOR_VERSION, 0, EGL_NONE])
            ?? throw new GpuException('EGL made no OpenGL ES 3.0 context: error '.eglGetError().'.');

        return new self($display, $context, null, null, true);
    }

    /**
     * The lent context with the display and the surfaces current with it.
     *
     * @throws GpuException When $context is not the current context: it is lent while it is current.
     */
    public static function lent(EGLContext $context): self
    {
        $current = eglGetCurrentContext();
        if (is_null($current) || $current->pointer() !== $context->pointer()) {
            throw new GpuException('An EGL context is lent while it is current; this one is not.');
        }
        $display = eglGetCurrentDisplay() ?? throw new GpuException('EGL answered no display for the current context.');

        return new self($display, $context, eglGetCurrentSurface(EGL_DRAW), eglGetCurrentSurface(EGL_READ), false);
    }

    public function alive(): bool
    {
        return $this->context->pointer() !== 0;
    }

    public function language(): string
    {
        return 'essl';
    }

    public function current(Closure $work): mixed
    {
        if (! $this->alive()) {
            throw new GpuException('The OpenGL context this device was made on is gone.');
        }
        $previous = eglGetCurrentContext();
        $previousDisplay = eglGetCurrentDisplay();
        $previousDraw = eglGetCurrentSurface(EGL_DRAW);
        $previousRead = eglGetCurrentSurface(EGL_READ);
        if (! eglMakeCurrent($this->display, $this->draw, $this->read, $this->context)) {
            throw new GpuException('EGL did not make the context current: error '.eglGetError().'.');
        }
        try {
            return $work();
        } finally {
            if (is_null($previous) || is_null($previousDisplay)) {
                eglMakeCurrent($this->display, null, null, null);
            } else {
                eglMakeCurrent($previousDisplay, $previousDraw, $previousRead, $previous);
            }
        }
    }

    public function __destruct()
    {
        if ($this->own && $this->alive()) {
            eglDestroyContext($this->display, $this->context);
            eglTerminate($this->display);
        }
    }
}
