<?php

declare(strict_types=1);

use Surface\Gpu\Gpu;
use Surface\Gpu\PassSpec;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\BufferSpec;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\StencilSpec;
use Surface\Gpu\SamplerSpec;
use Surface\Gpu\PipelineSpec;
use Surface\Gpu\VertexLayout;
use Surface\Gpu\ShaderSource;
use Surface\Contracts\Gpu\Feature;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\BufferUse;
use Surface\Contracts\Gpu\TextureUse;
use Surface\Contracts\Gpu\ShaderStage;
use Jovian\Engines\OpenGL\OpenGLDevice;
use Jovian\Engines\OpenGL\OpenGLDriver;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;
use Surface\Contracts\Gpu\CompareFunction;
use Jovian\Engines\OpenGL\OpenGLCglContext;

it('is the GPU driver registered as opengl, its own device on a context of its own', function (): void {
    expect(Gpu::driver('opengl'))->toBeInstanceOf(OpenGLDriver::class)
        ->and(Gpu::device())->toBeInstanceOf(OpenGLDevice::class)
        ->and(Gpu::device())->toBe(Gpu::device())
        ->and(Gpu::driver()->takes())->toBe([CGLContextObj::class]);
});

it('takes GLSL for desktop OpenGL, named glsl, and has no compute', function (): void {
    expect(device()->languages())->toBe(['glsl'])
        ->and(device()->supports(Feature::COMPUTE))->toBeFalse();
});

it('renders into each of the three formats, made as targets and cleared', function (): void {
    $color = target(4, 4);
    $other = target(4, 4, TextureFormat::BGRA8);
    $stencil = target(4, 4, TextureFormat::DEPTH_STENCIL);
    pass(new PassSpec($color, stencil: $stencil), fn () => null);
    pass(new PassSpec($other), fn () => null);

    expect(device()->renders(TextureFormat::RGBA8))->toBeTrue()
        ->and(device()->renders(TextureFormat::BGRA8))->toBeTrue()
        ->and(device()->renders(TextureFormat::DEPTH_STENCIL))->toBeTrue()
        ->and($stencil->format())->toBe(TextureFormat::DEPTH_STENCIL);
});

it('answers the samples the context takes, the same for every format, and refuses more', function (): void {
    $samples = device()->samples(TextureFormat::RGBA8);

    expect($samples)->toBe(device()->samples(TextureFormat::DEPTH_STENCIL))
        ->and($samples)->toBeGreaterThan(1)
        ->and(fn () => target(4, 4, samples: $samples * 2))
        ->toThrow(GpuException::class, "The 4 by 4 RGBA8 texture cannot be made: the context takes at most {$samples} samples.");
});

it('reads a color texture in either byte order, and the stencil format in none', function (): void {
    expect(device()->reads(TextureFormat::RGBA8, FormatSpec::rgba8Premultiplied()))->toBeTrue()
        ->and(device()->reads(TextureFormat::RGBA8, FormatSpec::bgra8Straight()))->toBeTrue()
        ->and(device()->reads(TextureFormat::BGRA8, FormatSpec::bgra8Premultiplied()))->toBeTrue()
        ->and(device()->reads(TextureFormat::BGRA8, FormatSpec::rgba8Straight()))->toBeTrue()
        ->and(device()->reads(TextureFormat::DEPTH_STENCIL, FormatSpec::rgba8Premultiplied()))->toBeFalse();
});

it('refuses code in no language it takes, code OpenGL refuses with its own text, and an entry point other than main', function (): void {
    expect(fn () => device()->shader(new ShaderCode(ShaderStage::VERTEX, 0, 0, ['spirv' => new ShaderSource('code', 'main')])))
        ->toThrow(GpuException::class, 'The shader is given in spirv and the device takes: glsl.')
        ->and(fn () => device()->shader(new ShaderCode(ShaderStage::VERTEX, 0, 0, ['glsl' => new ShaderSource("#version 410 core\nvoid main( {", 'main')])))
        ->toThrow(GpuException::class, 'The card refused the shader: ')
        ->and(fn () => device()->shader(new ShaderCode(ShaderStage::VERTEX, 0, 0, ['glsl' => new ShaderSource("#version 410 core\nvoid main() {}", 'run')])))
        ->toThrow(GpuException::class, "The card refused the shader: GLSL's entry point is main, not 'run'.");
});

it('makes a pipeline when it is asked for, and refuses one OpenGL does not link', function (): void {
    $vertex = shader(ShaderStage::VERTEX, 'placed');
    $fragment = shader(ShaderStage::FRAGMENT, 'sampled', textureSlots: 1);

    expect(fn () => device()->pipeline(new PipelineSpec($vertex, $fragment, new VertexLayout(), TextureFormat::RGBA8)))
        ->toThrow(GpuException::class, 'The card refused the pipeline: ');
});

it('refuses a pipeline in a pass of another shape, by name', function (): void {
    $vertex = shader(ShaderStage::VERTEX, 'covering');
    $fragment = shader(ShaderStage::FRAGMENT, 'solid', uniformSlots: 1);
    $samples = device()->samples(TextureFormat::RGBA8);
    $bgra = device()->pipeline(new PipelineSpec($vertex, $fragment, new VertexLayout(), TextureFormat::BGRA8));
    $multisampled = device()->pipeline(new PipelineSpec($vertex, $fragment, new VertexLayout(), TextureFormat::RGBA8, samples: $samples));
    $plain = device()->pipeline(new PipelineSpec($vertex, $fragment, new VertexLayout(), TextureFormat::RGBA8));
    $stenciled = device()->pipeline(new PipelineSpec($vertex, $fragment, new VertexLayout(), TextureFormat::RGBA8, stencil: new StencilSpec(CompareFunction::ALWAYS, writeMask: 0)));
    $commands = device()->commands();
    $pass = $commands->render(new PassSpec(target(4, 4)));
    $stencilPass = $commands->render(new PassSpec(target(4, 4), stencil: target(4, 4, TextureFormat::DEPTH_STENCIL)));

    try {
        expect(fn () => $pass->pipeline($bgra))
            ->toThrow(GpuException::class, "The pipeline is for a pass whose color format is BGRA8, and this pass's is RGBA8.")
            ->and(fn () => $pass->pipeline($multisampled))
            ->toThrow(GpuException::class, "The pipeline is for a pass whose sample count is {$samples}, and this pass's is 1.")
            ->and(fn () => $pass->pipeline($stenciled))
            ->toThrow(GpuException::class, "The pipeline is for a pass whose stencil target is one, and this pass's is none.")
            ->and(fn () => $stencilPass->pipeline($plain))
            ->toThrow(GpuException::class, "The pipeline is for a pass whose stencil target is none, and this pass's is one.")
            ->and(fn () => $pass->stencilReference(256))
            ->toThrow(InvalidArgumentException::class, 'A stencil reference is 0 to 255, got 256.');
    } finally {
        $pass->end();
        $stencilPass->end();
        $commands->submit();
    }
});

it('refuses in a pass what another device made', function (): void {
    $other = new OpenGLDevice(OpenGLCglContext::make());
    $theirs = $other->texture(new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::TARGET, TextureUse::SAMPLED]));
    $commands = device()->commands();
    $pass = $commands->render(new PassSpec(target(4, 4)));

    try {
        expect(fn () => device()->commands()->render(new PassSpec($theirs)))
            ->toThrow(GpuException::class, 'A texture, buffer, sampler, shader or pipeline made by another device was given to this one.')
            ->and(fn () => $pass->vertices(0, $other->buffer(new BufferSpec(16, BufferUse::VERTEX))))
            ->toThrow(GpuException::class, 'A texture, buffer, sampler, shader or pipeline made by another device was given to this one.')
            ->and(fn () => $pass->textures(ShaderStage::FRAGMENT, 0, $theirs, device()->sampler(new SamplerSpec())))
            ->toThrow(GpuException::class, 'A texture, buffer, sampler, shader or pipeline made by another device was given to this one.');
    } finally {
        $pass->end();
        $commands->submit();
    }
});

it('gives the same target for the same lent context, known by its handle, with a device of that context', function (): void {
    $lent = lentContext();
    $target = Gpu::target($lent->context);

    expect(Gpu::target(CGLContextObj::fromPointer($lent->context->pointer())))->toBe($target)
        ->and(Gpu::target(lentContext()->context))->not->toBe($target)
        ->and($target->format())->toBe(TextureFormat::RGBA8)
        ->and($target->device())->toBeInstanceOf(OpenGLDevice::class)
        ->and($target->device())->not->toBe(Gpu::device())
        ->and(fn () => Gpu::target(new stdClass()))
        ->toThrow(GpuException::class, 'The opengl driver presents into a CGLContextObj, not a stdClass.');
});

it('presents nothing into a lent context with no image, and refuses a texture of another device or format', function (): void {
    $target = Gpu::target(lentContext()->context);
    $own = $target->device()->texture(new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::TARGET]));

    expect($target->present($own))->toBeFalse()
        ->and(fn () => $target->present(target(4, 4)))
        ->toThrow(GpuException::class, 'A texture, buffer, sampler, shader or pipeline made by another device was given to this one.')
        ->and(fn () => $target->present($target->device()->texture(new TextureSpec(4, 4, TextureFormat::BGRA8, [TextureUse::TARGET]))))
        ->toThrow(GpuException::class, 'The texture is BGRA8 and the place is presented in RGBA8.');
});

it('puts back the context that was current around each call', function (): void {
    $lent = lentContext();
    device()->texture(new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::TARGET]));

    expect(CGLGetCurrentContext()?->pointer())->toBe($lent->context->pointer());
});

it('refuses to make a multisampled texture to sample', function (): void {
    expect(fn () => new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::SAMPLED], 4))
        ->toThrow(InvalidArgumentException::class, 'A texture of 4 samples is never sampled; resolve it into one that is.');
});
