<?php

namespace Jovian\Engines\OpenGL;

use Closure;
use Surface\Gpu\PassSpec;
use InvalidArgumentException;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Sampler;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\Pipeline;
use Surface\Contracts\Gpu\LoadAction;
use Surface\Contracts\Gpu\RenderPass;
use Surface\Contracts\Gpu\IndexFormat;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\GpuException;

/**
 * A pass on one OpenGL context. Each call is checked when it is made and kept; end() makes the context current once,
 * binds the pass's framebuffer, clears it, runs the calls in order, resolves, and puts the context back. A target's
 * first row is its top because every vertex stage ends by negating gl_Position.y; that mirrors winding, so the front
 * face topside names, counter-clockwise with the first row at the top, is OpenGL's clockwise.
 */
class OpenGLRenderPass implements RenderPass
{
    /** @var list<Closure(): void> */
    protected array $calls = [];

    protected ?OpenGLPipeline $pipeline = null;

    /** @var array<int, true> the vertex-buffer slots named so far */
    protected array $slots = [];

    protected bool $indexed = false;

    protected bool $ended = false;

    /** What the calls set as they run at end(). */
    protected ?OpenGLPipeline $running = null;

    protected int $reference = 0;

    /** @var array<int, array{OpenGLBuffer, int}> */
    protected array $vertexBuffers = [];

    /** @var array{OpenGLBuffer, IndexFormat, int}|null */
    protected ?array $indexBuffer = null;

    public function __construct(
        protected readonly OpenGLDevice $device,
        protected readonly PassSpec $spec,
    ) {}

    public function pipeline(Pipeline $pipeline): void
    {
        $this->device->mine($pipeline);
        /** @var OpenGLPipeline $pipeline */
        $wanted = $pipeline->spec;
        /** @var OpenGLTexture $color */
        $color = $this->spec->color;
        if ($wanted->format !== $color->format()) {
            throw GpuException::pipelineNotForPass('color format', $wanted->format->name, $color->format()->name);
        }
        if ($wanted->samples !== $color->samples) {
            throw GpuException::pipelineNotForPass('sample count', (string) $wanted->samples, (string) $color->samples);
        }
        if (is_null($wanted->stencil) !== is_null($this->spec->stencil)) {
            throw GpuException::pipelineNotForPass('stencil target', is_null($wanted->stencil) ? 'none' : 'one', is_null($this->spec->stencil) ? 'none' : 'one');
        }
        $this->pipeline = $pipeline;
        $this->calls[] = function () use ($pipeline): void {
            $spec = $pipeline->spec;
            $this->running = $pipeline;
            glUseProgram($pipeline->program);
            glBindVertexArray($pipeline->vertexArray);
            if (is_null($spec->blend)) {
                glDisable(GL_BLEND);
            } else {
                glEnable(GL_BLEND);
                glBlendFuncSeparate(
                    OpenGLFormats::blendFactor($spec->blend->colorSource),
                    OpenGLFormats::blendFactor($spec->blend->colorDestination),
                    OpenGLFormats::blendFactor($spec->blend->alphaSource),
                    OpenGLFormats::blendFactor($spec->blend->alphaDestination),
                );
                glBlendEquation(OpenGLFormats::blendOperation($spec->blend->operation));
            }
            glColorMask($spec->writesColor, $spec->writesColor, $spec->writesColor, $spec->writesColor);
            if (is_null($spec->stencil)) {
                glDisable(GL_STENCIL_TEST);
            } else {
                glEnable(GL_STENCIL_TEST);
                glStencilFunc(OpenGLFormats::compare($spec->stencil->compare), $this->reference, $spec->stencil->readMask);
                glStencilMask($spec->stencil->writeMask);
                foreach ([GL_FRONT => $spec->stencil->front, GL_BACK => $spec->stencil->back] as $face => $operations) {
                    glStencilOpSeparate(
                        $face,
                        OpenGLFormats::stencil($operations->fail),
                        OpenGLFormats::stencil($operations->depthFail),
                        OpenGLFormats::stencil($operations->pass),
                    );
                }
            }
            glFrontFace(GL_CW);
        };
    }

    /** OpenGL's viewport is in whole pixels: each number is rounded to the nearest. */
    public function viewport(float $x, float $y, float $width, float $height): void
    {
        $this->calls[] = fn () => glViewport((int) round($x), (int) round($y), (int) round($width), (int) round($height));
    }

    public function scissor(int $x, int $y, int $width, int $height): void
    {
        [$targetWidth, $targetHeight] = $this->spec->color->size();
        $left = min($targetWidth, max(0, $x));
        $top = min($targetHeight, max(0, $y));
        $right = max($left, min($targetWidth, $x + $width));
        $bottom = max($top, min($targetHeight, $y + $height));
        $this->calls[] = function () use ($left, $top, $right, $bottom): void {
            glEnable(GL_SCISSOR_TEST);
            glScissor($left, $top, $right - $left, $bottom - $top);
        };
    }

    public function stencilReference(int $reference): void
    {
        if ($reference < 0 || $reference > 0xFF) {
            throw new InvalidArgumentException("A stencil reference is 0 to 255, got {$reference}.");
        }
        $this->calls[] = function () use ($reference): void {
            $this->reference = $reference;
            $stencil = $this->running?->spec->stencil;
            if (! is_null($stencil)) {
                glStencilFunc(OpenGLFormats::compare($stencil->compare), $reference, $stencil->readMask);
            }
        };
    }

    public function vertices(int $slot, Buffer $buffer, int $offset = 0): void
    {
        $this->device->mine($buffer);
        /** @var OpenGLBuffer $buffer */
        $this->slots[$slot] = true;
        $this->calls[] = function () use ($slot, $buffer, $offset): void {
            $this->vertexBuffers[$slot] = [$buffer, $offset];
        };
    }

    public function indices(Buffer $buffer, IndexFormat $format, int $offset = 0): void
    {
        $this->device->mine($buffer);
        /** @var OpenGLBuffer $buffer */
        $this->indexed = true;
        $this->calls[] = function () use ($buffer, $format, $offset): void {
            $this->indexBuffer = [$buffer, $format, $offset];
        };
    }

    public function textures(ShaderStage $stage, int $slot, Texture $texture, Sampler $sampler): void
    {
        $this->device->mine($texture);
        $this->device->mine($sampler);
        /** @var OpenGLTexture $texture */
        /** @var OpenGLSampler $sampler */
        if ($texture->renderbuffer) {
            throw new GpuException('A stencil or multisampled texture is never sampled.');
        }
        $unit = OpenGLFormats::unit($stage, $slot);
        $this->calls[] = function () use ($unit, $texture, $sampler): void {
            glActiveTexture(GL_TEXTURE0 + $unit);
            glBindTexture(GL_TEXTURE_2D, $texture->name);
            glBindSampler($unit, $sampler->name);
        };
    }

    public function uniforms(ShaderStage $stage, int $slot, string $values): void
    {
        $binding = OpenGLFormats::binding($stage, $slot);
        $this->calls[] = function () use ($binding, $values): void {
            $buffer = $this->device->uniformBuffer($binding);
            glBindBuffer(GL_UNIFORM_BUFFER, $buffer);
            glBufferData(GL_UNIFORM_BUFFER, strlen($values), $values, GL_STREAM_DRAW);
            glBindBufferRange(GL_UNIFORM_BUFFER, $binding, $buffer, 0, strlen($values));
        };
    }

    public function draw(int $vertices, int $instances = 1, int $firstVertex = 0): void
    {
        $mode = $this->drawable();
        $this->calls[] = function () use ($mode, $vertices, $instances, $firstVertex): void {
            $this->attributes();
            glDrawArraysInstanced($mode, $firstVertex, $vertices, $instances);
        };
    }

    public function drawIndexed(int $indices, int $instances = 1, int $firstIndex = 0): void
    {
        $mode = $this->drawable();
        if (! $this->indexed) {
            throw new GpuException('A pass draws indexed only after indices() names the buffer.');
        }
        $this->calls[] = function () use ($mode, $indices, $instances, $firstIndex): void {
            $this->attributes();
            [$buffer, $format, $offset] = $this->indexBuffer;
            glBindBuffer(GL_ELEMENT_ARRAY_BUFFER, $buffer->name);
            glDrawElementsInstanced($mode, $indices, OpenGLFormats::index($format), $offset + $firstIndex * OpenGLFormats::indexSize($format), $instances);
        };
    }

    /** @throws GpuException When OpenGL answered an error, or the pass's framebuffer is not complete. */
    public function end(): void
    {
        if ($this->ended) {
            return;
        }
        $this->ended = true;
        $this->device->context->current(function (): void {
            /** @var OpenGLTexture $color */
            $color = $this->spec->color;
            /** @var OpenGLTexture|null $stencil */
            $stencil = $this->spec->stencil;
            [$width, $height] = $color->size();
            $framebuffer = $this->device->framebuffer($color, GL_FRAMEBUFFER, $stencil);
            try {
                glDrawBuffers(1, [GL_COLOR_ATTACHMENT0]);
                glViewport(0, 0, $width, $height);
                glDisable(GL_SCISSOR_TEST);
                glDisable(GL_CULL_FACE);
                glDisable(GL_DEPTH_TEST);
                $clear = 0;
                if ($this->spec->load === LoadAction::CLEAR) {
                    glColorMask(true, true, true, true);
                    $tint = $this->spec->clear;
                    glClearColor($tint->red, $tint->green, $tint->blue, $tint->alpha);
                    $clear |= GL_COLOR_BUFFER_BIT;
                }
                if (! is_null($stencil) && $this->spec->stencilLoad === LoadAction::CLEAR) {
                    glStencilMask(0xFF);
                    glClearStencil($this->spec->stencilClear);
                    $clear |= GL_STENCIL_BUFFER_BIT;
                }
                if ($clear !== 0) {
                    glClear($clear);
                }
                foreach ($this->calls as $call) {
                    $call();
                }
                if (! is_null($this->spec->resolve)) {
                    /** @var OpenGLTexture $resolve */
                    $resolve = $this->spec->resolve;
                    $into = $this->device->framebuffer($resolve, GL_DRAW_FRAMEBUFFER);
                    glBindFramebuffer(GL_READ_FRAMEBUFFER, $framebuffer);
                    glDisable(GL_SCISSOR_TEST);
                    glBlitFramebuffer(0, 0, $width, $height, 0, 0, $width, $height, GL_COLOR_BUFFER_BIT, GL_NEAREST);
                    glDeleteFramebuffers(1, [$into]);
                }
                $error = glGetError();
                if ($error !== GL_NO_ERROR) {
                    throw new GpuException(sprintf('OpenGL answered error 0x%04X in the pass.', $error));
                }
            } finally {
                glBindFramebuffer(GL_FRAMEBUFFER, 0);
                glBindVertexArray(0);
                glUseProgram(0);
                glDeleteFramebuffers(1, [$framebuffer]);
            }
        });
    }

    /**
     * The primitive of the pipeline named so far, once every vertex buffer its layout reads has been named.
     *
     * @throws GpuException When no pipeline is named, or a buffer its layout reads is not.
     */
    protected function drawable(): int
    {
        $pipeline = $this->pipeline ?? throw new GpuException('A pass draws only after pipeline() names one.');
        foreach (array_keys($pipeline->spec->layout->buffers) as $slot) {
            if (! isset($this->slots[$slot])) {
                throw new GpuException("The pipeline reads vertex buffer {$slot}, which vertices() has not named.");
            }
        }

        return OpenGLFormats::primitive($pipeline->spec->primitive);
    }

    /** Points each attribute of the running pipeline's layout at its buffer. Runs at end(). */
    protected function attributes(): void
    {
        $layout = $this->running->spec->layout;
        foreach ($layout->attributes as $attribute) {
            [$buffer, $offset] = $this->vertexBuffers[$attribute->buffer];
            $source = $layout->buffers[$attribute->buffer];
            [$size, $type, $normalized] = OpenGLFormats::vertex($attribute->format);
            glBindBuffer(GL_ARRAY_BUFFER, $buffer->name);
            glEnableVertexAttribArray($attribute->location);
            glVertexAttribPointer($attribute->location, $size, $type, $normalized, $source->stride, $offset + $attribute->offset);
            glVertexAttribDivisor($attribute->location, OpenGLFormats::divisor($source->rate));
        }
        glBindBuffer(GL_ARRAY_BUFFER, 0);
    }
}
