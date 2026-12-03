<?php

namespace Jovian\Engines\OpenGL;

use Surface\Gpu\BufferSpec;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\SamplerSpec;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\PipelineSpec;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Shader;
use Surface\Contracts\Gpu\Feature;
use Surface\Contracts\Gpu\Sampler;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\Commands;
use Surface\Contracts\Gpu\Pipeline;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * A device on one OpenGL context: the driver's own with no window, or one lent with its window. Every call makes the
 * context current and puts back the one that was. A target's first row is its top because every vertex stage ends by
 * negating gl_Position.y, so nothing is flipped to read.
 */
class OpenGLDevice implements Device
{
    protected readonly int $maxSamples;

    protected readonly int $maxSize;

    protected readonly bool $bgra;

    /** @var array<int, int> the uniform buffer kept at each binding point */
    protected array $uniformBuffers = [];

    public function __construct(public readonly OpenGLContext $context)
    {
        [$this->maxSamples, $this->maxSize, $this->bgra] = $context->current(function (): array {
            $samples = null;
            glGetIntegerv(GL_MAX_SAMPLES, $samples);
            $size = null;
            glGetIntegerv(GL_MAX_TEXTURE_SIZE, $size);

            return [$samples[0], $size[0], $this->context->language() === 'glsl' || $this->extension('GL_EXT_texture_format_BGRA8888')];
        });
    }

    /** OpenGL 4.1 core and OpenGL ES 3.0 have no compute shaders. */
    public function supports(Feature $feature): bool
    {
        return false;
    }

    /** Both formats of color are stored as RGBA8; BGRA8's byte order needs desktop OpenGL or EXT_texture_format_BGRA8888. */
    public function renders(TextureFormat $format): bool
    {
        return $format !== TextureFormat::BGRA8 || $this->bgra;
    }

    /** GL_MAX_SAMPLES, the same for every format: OpenGL 4.1 core has no query for one format. */
    public function samples(TextureFormat $format): int
    {
        return $this->maxSamples;
    }

    /** Desktop OpenGL reads a color texture in either byte order; OpenGL ES reads it in RGBA only. */
    public function reads(TextureFormat $format, FormatSpec $memory): bool
    {
        if ($format === TextureFormat::DEPTH_STENCIL) {
            return false;
        }
        $orders = $this->context->language() === 'glsl'
            ? [FormatSpec::rgba8Premultiplied(), FormatSpec::rgba8Straight(), FormatSpec::bgra8Premultiplied(), FormatSpec::bgra8Straight()]
            : [FormatSpec::rgba8Premultiplied(), FormatSpec::rgba8Straight()];
        foreach ($orders as $order) {
            if ($order->equals($memory)) {
                return true;
            }
        }

        return false;
    }

    public function languages(): array
    {
        return [$this->context->language()];
    }

    public function texture(TextureSpec $spec): Texture
    {
        if (! $this->renders($spec->format)) {
            throw GpuException::textureNotMade($spec, 'this context has no BGRA byte order.');
        }
        if ($spec->samples > $this->maxSamples) {
            throw GpuException::textureNotMade($spec, "the context takes at most {$this->maxSamples} samples.");
        }
        if ($spec->width > $this->maxSize || $spec->height > $this->maxSize) {
            throw GpuException::textureNotMade($spec, "the context takes at most {$this->maxSize} pixels a side.");
        }
        $renderbuffer = $spec->format === TextureFormat::DEPTH_STENCIL || $spec->samples > 1;
        $name = $this->context->current(function () use ($spec, $renderbuffer): int {
            $names = null;
            if ($renderbuffer) {
                glGenRenderbuffers(1, $names);
                glBindRenderbuffer(GL_RENDERBUFFER, $names[0]);
                $internal = $spec->format === TextureFormat::DEPTH_STENCIL ? GL_DEPTH24_STENCIL8 : GL_RGBA8;
                $spec->samples > 1
                    ? glRenderbufferStorageMultisample(GL_RENDERBUFFER, $spec->samples, $internal, $spec->width, $spec->height)
                    : glRenderbufferStorage(GL_RENDERBUFFER, $internal, $spec->width, $spec->height);
                glBindRenderbuffer(GL_RENDERBUFFER, 0);
            } else {
                glGenTextures(1, $names);
                glBindTexture(GL_TEXTURE_2D, $names[0]);
                glTexImage2D(GL_TEXTURE_2D, 0, GL_RGBA8, $spec->width, $spec->height, 0, GL_RGBA, GL_UNSIGNED_BYTE, null);
                glTexParameteri(GL_TEXTURE_2D, GL_TEXTURE_MIN_FILTER, GL_NEAREST);
                glBindTexture(GL_TEXTURE_2D, 0);
            }
            $error = glGetError();
            if ($error !== GL_NO_ERROR) {
                $renderbuffer ? glDeleteRenderbuffers(1, $names) : glDeleteTextures(1, $names);
                throw GpuException::textureNotMade($spec, sprintf('OpenGL answered error 0x%04X.', $error));
            }

            return $names[0];
        });

        return new OpenGLTexture($this, $name, $renderbuffer, $spec->format, $spec->width, $spec->height, $spec->samples);
    }

    public function buffer(BufferSpec $spec): Buffer
    {
        $name = $this->context->current(function () use ($spec): int {
            $names = null;
            glGenBuffers(1, $names);
            glBindBuffer(GL_ARRAY_BUFFER, $names[0]);
            glBufferData(GL_ARRAY_BUFFER, $spec->length, null, GL_STATIC_DRAW);
            glBindBuffer(GL_ARRAY_BUFFER, 0);
            $error = glGetError();
            if ($error !== GL_NO_ERROR) {
                glDeleteBuffers(1, $names);
                throw new GpuException(sprintf("OpenGL made no buffer of {$spec->length} bytes: error 0x%04X.", $error));
            }

            return $names[0];
        });

        return new OpenGLBuffer($this, $name, $spec->length);
    }

    public function sampler(SamplerSpec $spec): Sampler
    {
        $name = $this->context->current(function () use ($spec): int {
            $names = null;
            glGenSamplers(1, $names);
            glSamplerParameteri($names[0], GL_TEXTURE_MIN_FILTER, OpenGLFormats::filter($spec->shrunk));
            glSamplerParameteri($names[0], GL_TEXTURE_MAG_FILTER, OpenGLFormats::filter($spec->enlarged));
            glSamplerParameteri($names[0], GL_TEXTURE_WRAP_S, OpenGLFormats::address($spec->across));
            glSamplerParameteri($names[0], GL_TEXTURE_WRAP_T, OpenGLFormats::address($spec->down));

            return $names[0];
        });

        return new OpenGLSampler($this, $name);
    }

    /** GLSL's entry point is always main; code naming another is refused. */
    public function shader(ShaderCode $code): Shader
    {
        $language = $this->context->language();
        $source = $code->sources[$language] ?? throw GpuException::noLanguage($code->languages(), $this->languages());
        if ($source->entryPoint !== 'main') {
            throw GpuException::shaderRefused("GLSL's entry point is main, not '{$source->entryPoint}'.");
        }
        $name = $this->context->current(function () use ($code, $source): int {
            $shader = glCreateShader($code->stage === ShaderStage::VERTEX ? GL_VERTEX_SHADER : GL_FRAGMENT_SHADER);
            glShaderSource($shader, 1, [$source->code], null);
            glCompileShader($shader);
            $status = null;
            glGetShaderiv($shader, GL_COMPILE_STATUS, $status);
            if ($status !== GL_TRUE) {
                $length = null;
                glGetShaderiv($shader, GL_INFO_LOG_LENGTH, $length);
                $written = null;
                $log = null;
                glGetShaderInfoLog($shader, max(1, (int) $length), $written, $log);
                glDeleteShader($shader);
                throw GpuException::shaderRefused(trim((string) $log));
            }

            return $shader;
        });

        return new OpenGLShader($this, $name, $code);
    }

    /**
     * Links the two stages and binds each slot by its name, once: a stage's texture slots to their units and its
     * uniform blocks to their binding points.
     */
    public function pipeline(PipelineSpec $spec): Pipeline
    {
        $this->mine($spec->vertex);
        $this->mine($spec->fragment);
        /** @var OpenGLShader $vertex */
        $vertex = $spec->vertex;
        /** @var OpenGLShader $fragment */
        $fragment = $spec->fragment;
        [$program, $vertexArray] = $this->context->current(function () use ($vertex, $fragment): array {
            $program = glCreateProgram();
            glAttachShader($program, $vertex->name);
            glAttachShader($program, $fragment->name);
            glLinkProgram($program);
            $status = null;
            glGetProgramiv($program, GL_LINK_STATUS, $status);
            if ($status !== GL_TRUE) {
                $length = null;
                glGetProgramiv($program, GL_INFO_LOG_LENGTH, $length);
                $written = null;
                $log = null;
                glGetProgramInfoLog($program, max(1, (int) $length), $written, $log);
                glDeleteProgram($program);
                throw GpuException::pipelineRefused(trim((string) $log));
            }
            glUseProgram($program);
            foreach ([$vertex, $fragment] as $shader) {
                $stage = $shader->code->stage;
                for ($slot = 0; $slot < $shader->code->textureSlots; $slot++) {
                    $location = glGetUniformLocation($program, OpenGLFormats::textureName($stage, $slot));
                    if ($location >= 0) {
                        glUniform1i($location, OpenGLFormats::unit($stage, $slot));
                    }
                }
                for ($slot = 0; $slot < $shader->code->uniformSlots; $slot++) {
                    $index = glGetUniformBlockIndex($program, OpenGLFormats::uniformName($stage, $slot));
                    if ($index !== GL_INVALID_INDEX) {
                        glUniformBlockBinding($program, $index, OpenGLFormats::binding($stage, $slot));
                    }
                }
            }
            glUseProgram(0);
            $arrays = null;
            glGenVertexArrays(1, $arrays);

            return [$program, $arrays[0]];
        });

        return new OpenGLPipeline($this, $program, $vertexArray, $spec);
    }

    public function commands(): Commands
    {
        return new OpenGLCommands($this);
    }

    /** The texture's rows read top row first, into a pixel-pack buffer mapped for as long as the answer lives. */
    public function read(Texture $texture, FormatSpec $format): PixelMemory
    {
        $this->mine($texture);
        if (! $this->reads($texture->format(), $format)) {
            throw GpuException::formatNotRead($texture->format(), $format);
        }
        /** @var OpenGLTexture $texture */
        if ($texture->renderbuffer) {
            throw new GpuException("A texture of {$texture->samples} samples is not read; resolve it into one that is.");
        }
        [$width, $height] = $texture->size();
        $order = $this->order($format);
        [$buffer, $address] = $this->context->current(function () use ($texture, $width, $height, $order): array {
            $framebuffer = $this->framebuffer($texture, GL_READ_FRAMEBUFFER);
            glReadBuffer(GL_COLOR_ATTACHMENT0);
            $names = null;
            glGenBuffers(1, $names);
            glBindBuffer(GL_PIXEL_PACK_BUFFER, $names[0]);
            glBufferData(GL_PIXEL_PACK_BUFFER, $width * $height * 4, null, GL_STREAM_READ);
            glPixelStorei(GL_PACK_ALIGNMENT, 4);
            glPixelStorei(GL_PACK_ROW_LENGTH, 0);
            glReadPixels(0, 0, $width, $height, $order, GL_UNSIGNED_BYTE, 0);
            $address = glMapBufferRange(GL_PIXEL_PACK_BUFFER, 0, $width * $height * 4, GL_MAP_READ_BIT);
            glBindBuffer(GL_PIXEL_PACK_BUFFER, 0);
            glBindFramebuffer(GL_READ_FRAMEBUFFER, 0);
            glDeleteFramebuffers(1, [$framebuffer]);
            if ($address === 0) {
                $error = glGetError();
                glDeleteBuffers(1, $names);
                throw new GpuException(sprintf('OpenGL mapped no memory to read into: error 0x%04X.', $error));
            }

            return [$names[0], $address];
        });

        return new PixelMemory($address, $width, $height, $width * 4, $format, new OpenGLReadMemory($this, $buffer));
    }

    /**
     * Refuses a texture, buffer, sampler, shader or pipeline another device made.
     *
     * @throws GpuException When $handle is not this device's.
     */
    public function mine(object $handle): void
    {
        $ours = ($handle instanceof OpenGLTexture || $handle instanceof OpenGLBuffer || $handle instanceof OpenGLSampler
            || $handle instanceof OpenGLShader || $handle instanceof OpenGLPipeline) && $handle->device === $this;
        if (! $ours) {
            throw GpuException::anotherDevice();
        }
    }

    /**
     * A framebuffer with $texture as its color attachment, bound at $target. Called with the context current.
     *
     * @throws GpuException When the framebuffer is not complete.
     */
    public function framebuffer(OpenGLTexture $texture, int $target, ?OpenGLTexture $stencil = null): int
    {
        $names = null;
        glGenFramebuffers(1, $names);
        glBindFramebuffer($target, $names[0]);
        $texture->renderbuffer
            ? glFramebufferRenderbuffer($target, GL_COLOR_ATTACHMENT0, GL_RENDERBUFFER, $texture->name)
            : glFramebufferTexture2D($target, GL_COLOR_ATTACHMENT0, GL_TEXTURE_2D, $texture->name, 0);
        if (! is_null($stencil)) {
            glFramebufferRenderbuffer($target, GL_DEPTH_STENCIL_ATTACHMENT, GL_RENDERBUFFER, $stencil->name);
        }
        $status = glCheckFramebufferStatus($target);
        if ($status !== GL_FRAMEBUFFER_COMPLETE) {
            glBindFramebuffer($target, 0);
            glDeleteFramebuffers(1, $names);
            throw new GpuException(sprintf('The framebuffer over the texture is not complete: status 0x%04X.', $status));
        }

        return $names[0];
    }

    /** The uniform buffer kept at a binding point, made the first time. Called with the context current. */
    public function uniformBuffer(int $binding): int
    {
        if (! isset($this->uniformBuffers[$binding])) {
            $names = null;
            glGenBuffers(1, $names);
            $this->uniformBuffers[$binding] = $names[0];
        }

        return $this->uniformBuffers[$binding];
    }

    /** The OpenGL format of memory in $format's byte order. */
    public function order(FormatSpec $format): int
    {
        foreach ([FormatSpec::rgba8Premultiplied(), FormatSpec::rgba8Straight()] as $rgba) {
            if ($rgba->equals($format)) {
                return GL_RGBA;
            }
        }

        return $this->context->language() === 'glsl' ? GL_BGRA : GL_BGRA_EXT;
    }

    public function __destruct()
    {
        if ($this->uniformBuffers === [] || ! $this->context->alive()) {
            return;
        }
        $this->context->current(fn () => glDeleteBuffers(count($this->uniformBuffers), array_values($this->uniformBuffers)));
    }

    /** Whether the context lists $name among its extensions. Called with the context current. */
    protected function extension(string $name): bool
    {
        $count = null;
        glGetIntegerv(GL_NUM_EXTENSIONS, $count);
        for ($index = 0; $index < $count[0]; $index++) {
            if (glGetStringi(GL_EXTENSIONS, $index) === $name) {
                return true;
            }
        }

        return false;
    }
}
