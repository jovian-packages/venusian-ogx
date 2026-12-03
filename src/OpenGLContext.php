<?php

namespace Jovian\Engines\OpenGL;

use Closure;

/**
 * An OpenGL context a device's calls run on. Each call makes it current and puts back the context that was current
 * before; once the context is gone, a release calls nothing.
 */
abstract class OpenGLContext
{
    /** Whether the context still exists. */
    abstract public function alive(): bool;

    /** The name of the shading language this context takes: 'glsl' or 'essl'. */
    abstract public function language(): string;

    /**
     * Runs $work with this context current, then puts back the one that was current.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    abstract public function current(Closure $work): mixed;
}
