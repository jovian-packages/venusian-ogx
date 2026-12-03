<?php

namespace Jovian\Engines\OpenGL;

use Closure;
use CGLContextObj;
use Surface\Contracts\Gpu\GpuException;

/** A CGL context on macOS: an OpenGL 4.1 core context of the driver's own with no window, or one lent to it. */
class OpenGLCglContext extends OpenGLContext
{
    public function __construct(
        public readonly CGLContextObj $context,
        protected readonly bool $own,
    ) {}

    /**
     * A hardware OpenGL 4.1 core context with no drawable.
     *
     * @throws GpuException When CGL chooses no pixel format or makes no context.
     */
    public static function make(): self
    {
        $pixelFormat = null;
        $count = null;
        $error = CGLChoosePixelFormat([kCGLPFAOpenGLProfile, kCGLOGLPVersion_GL4_Core, kCGLPFAAccelerated, 0], $pixelFormat, $count);
        if ($error !== kCGLNoError || is_null($pixelFormat)) {
            throw new GpuException('CGL chose no OpenGL 4.1 core pixel format: '.(CGLErrorString($error) ?? "error {$error}").'.');
        }
        $context = null;
        $error = CGLCreateContext($pixelFormat, null, $context);
        CGLDestroyPixelFormat($pixelFormat);
        if ($error !== kCGLNoError || is_null($context)) {
            throw new GpuException('CGL made no context: '.(CGLErrorString($error) ?? "error {$error}").'.');
        }

        return new self($context, true);
    }

    public function alive(): bool
    {
        return $this->context->pointer() !== 0;
    }

    public function language(): string
    {
        return 'glsl';
    }

    public function current(Closure $work): mixed
    {
        if (! $this->alive()) {
            throw new GpuException('The OpenGL context this device was made on is gone.');
        }
        $previous = CGLGetCurrentContext();
        $error = CGLSetCurrentContext($this->context);
        if ($error !== kCGLNoError) {
            throw new GpuException('CGL did not make the context current: '.(CGLErrorString($error) ?? "error {$error}").'.');
        }
        try {
            return $work();
        } finally {
            CGLSetCurrentContext($previous);
        }
    }

    public function __destruct()
    {
        if ($this->own && $this->alive()) {
            CGLReleaseContext($this->context);
        }
    }
}
