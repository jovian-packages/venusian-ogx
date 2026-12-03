<?php

namespace Jovian\Engines\OpenGL;

use EGLContext;
use CGLContextObj;
use WeakReference;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\GpuDriver;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\GpuException;

/**
 * The 'opengl' GPU driver: a device for each context. Its own device is on a context of its own with no window: CGL
 * with OpenGL 4.1 core on macOS, EGL with OpenGL ES 3.0 on Linux. A lent context is known by its native handle, with
 * the surface current with it on Linux, and its target is kept weakly.
 */
class OpenGLDriver implements GpuDriver
{
    protected ?OpenGLDevice $device = null;

    /** @var array<string, WeakReference<OpenGLSwapTarget>> */
    protected array $targets = [];

    public function __construct()
    {
        $this->validateInstallation();
    }

    public function takes(): array
    {
        return [PHP_OS_FAMILY === 'Darwin' ? CGLContextObj::class : EGLContext::class];
    }

    public function device(): Device
    {
        return $this->device ??= new OpenGLDevice(PHP_OS_FAMILY === 'Darwin' ? OpenGLCglContext::make() : OpenGLEglContext::make());
    }

    /** A CGL context on macOS; on Linux an EGL context that is current, with the surface current with it. */
    public function target(object $lent): SwapTarget
    {
        $form = $this->takes()[0];
        if (! $lent instanceof $form) {
            throw new GpuException("The opengl driver presents into a {$form}, not a ".$lent::class.'.');
        }
        if ($lent->pointer() === 0) {
            throw new GpuException('The lent context is released.');
        }
        foreach ($this->targets as $handle => $kept) {
            if (is_null($kept->get())) {
                unset($this->targets[$handle]);
            }
        }
        $context = $lent instanceof CGLContextObj ? new OpenGLCglContext($lent, false) : OpenGLEglContext::lent($lent);
        $handle = $context instanceof OpenGLEglContext
            ? $lent->pointer().':'.($context->draw?->pointer() ?? 0)
            : (string) $lent->pointer();
        $target = ($this->targets[$handle] ?? null)?->get();
        if (is_null($target)) {
            $target = new OpenGLSwapTarget(new OpenGLDevice($context));
            $this->targets[$handle] = WeakReference::create($target);
        }

        return $target;
    }

    protected function validateInstallation(): void
    {
        if (! function_exists('glGenSamplers') || ! function_exists('glDrawElementsInstanced') || ! defined('GL_LESS')) {
            throw new GpuException("Missing ext-opengl with glGenSamplers(), glDrawElementsInstanced() and GL_LESS: install it using 'pie install php-io-extensions/opengl'");
        }
    }
}
