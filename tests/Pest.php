<?php

declare(strict_types=1);

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Gpu\GpuException;
use Surface\Core\Providers\TopsideServiceProvider;
use Jovian\Engines\OpenGL\Providers\VenusianOpenGLServiceProvider;

/*
| A real framework core with topside and this package's provider: the device is reached through topside's GPU
| manager. Every test draws on the card in a context with no window; none presents on glass. ext-posi, the suite's
| alone, writes the memory a test hands over and reads the pixels read() answers.
*/

extension_loaded('opengl') || throw new RuntimeException('ext-opengl is not loaded in this PHP; these tests need it.');

pest()->beforeEach(function (): void {
    $this->app = core();
    try {
        device();
    } catch (GpuException $error) {
        $this->markTestSkipped('This machine makes no OpenGL context: '.$error->getMessage());
    }
})->afterEach(function (): void {
    freeMemory();
})->in('Unit');

/** A booted framework core with topside's providers and this package's, its GPU driver 'opengl'. */
function core(): RenderedInstance
{
    $app = new RenderedInstance(sys_get_temp_dir());
    $app->registerInstance('config', new Repository([
        'app' => ['name' => 'venusian-opengl-tests'],
        'main' => ['title' => 'OpenGL Tests'],
        'gpu' => ['default' => 'opengl'],
    ]));
    $app->register(TopsideServiceProvider::class);
    $app->register(VenusianOpenGLServiceProvider::class);
    $app->boot();

    return $app;
}

require_once __DIR__.'/Support/card.php';
