<?php

namespace Jovian\Engines\OpenGL\Providers;

use Surface\Gpu\Gpu;
use Jovian\Engines\OpenGL\OpenGLDriver;
use Voyager\NutsAndBolts\ServiceProvider;

/** Registers the 'opengl' GPU driver with topside's GPU component. Registering builds nothing. */
class VenusianOpenGLServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gpu::extend('opengl', fn () => new OpenGLDriver());
    }
}
