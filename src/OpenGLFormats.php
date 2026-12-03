<?php

namespace Jovian\Engines\OpenGL;

use Surface\Contracts\Gpu\VertexRate;
use Surface\Contracts\Gpu\IndexFormat;
use Surface\Contracts\Gpu\BlendFactor;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\VertexFormat;
use Surface\Contracts\Gpu\PrimitiveKind;
use Surface\Contracts\Gpu\SamplerFilter;
use Surface\Contracts\Gpu\BlendOperation;
use Surface\Contracts\Gpu\SamplerAddress;
use Surface\Contracts\Gpu\CompareFunction;
use Surface\Contracts\Gpu\StencilOperation;

/**
 * Each case of topside's GPU enums as OpenGL names it, and where a slot of a stage is bound: a texture slot at a
 * texture unit, a uniform-block slot at a uniform-buffer binding point.
 */
class OpenGLFormats
{
    public static function blendFactor(BlendFactor $factor): int
    {
        return match ($factor) {
            BlendFactor::ZERO => GL_ZERO,
            BlendFactor::ONE => GL_ONE,
            BlendFactor::SOURCE_COLOR => GL_SRC_COLOR,
            BlendFactor::ONE_MINUS_SOURCE_COLOR => GL_ONE_MINUS_SRC_COLOR,
            BlendFactor::DESTINATION_COLOR => GL_DST_COLOR,
            BlendFactor::ONE_MINUS_DESTINATION_COLOR => GL_ONE_MINUS_DST_COLOR,
            BlendFactor::SOURCE_ALPHA => GL_SRC_ALPHA,
            BlendFactor::ONE_MINUS_SOURCE_ALPHA => GL_ONE_MINUS_SRC_ALPHA,
            BlendFactor::DESTINATION_ALPHA => GL_DST_ALPHA,
            BlendFactor::ONE_MINUS_DESTINATION_ALPHA => GL_ONE_MINUS_DST_ALPHA,
        };
    }

    public static function blendOperation(BlendOperation $operation): int
    {
        return match ($operation) {
            BlendOperation::ADD => GL_FUNC_ADD,
            BlendOperation::SUBTRACT => GL_FUNC_SUBTRACT,
            BlendOperation::REVERSE_SUBTRACT => GL_FUNC_REVERSE_SUBTRACT,
            BlendOperation::MIN => GL_MIN,
            BlendOperation::MAX => GL_MAX,
        };
    }

    public static function compare(CompareFunction $function): int
    {
        return match ($function) {
            CompareFunction::NEVER => GL_NEVER,
            CompareFunction::LESS => GL_LESS,
            CompareFunction::EQUAL => GL_EQUAL,
            CompareFunction::LESS_OR_EQUAL => GL_LEQUAL,
            CompareFunction::GREATER => GL_GREATER,
            CompareFunction::NOT_EQUAL => GL_NOTEQUAL,
            CompareFunction::GREATER_OR_EQUAL => GL_GEQUAL,
            CompareFunction::ALWAYS => GL_ALWAYS,
        };
    }

    public static function stencil(StencilOperation $operation): int
    {
        return match ($operation) {
            StencilOperation::KEEP => GL_KEEP,
            StencilOperation::ZERO => GL_ZERO,
            StencilOperation::REPLACE => GL_REPLACE,
            StencilOperation::INCREMENT_CLAMP => GL_INCR,
            StencilOperation::DECREMENT_CLAMP => GL_DECR,
            StencilOperation::INVERT => GL_INVERT,
            StencilOperation::INCREMENT_WRAP => GL_INCR_WRAP,
            StencilOperation::DECREMENT_WRAP => GL_DECR_WRAP,
        };
    }

    public static function primitive(PrimitiveKind $kind): int
    {
        return match ($kind) {
            PrimitiveKind::TRIANGLE_LIST => GL_TRIANGLES,
            PrimitiveKind::TRIANGLE_STRIP => GL_TRIANGLE_STRIP,
        };
    }

    /** @return array{int, int, bool} the component count, the component type and whether it is normalized */
    public static function vertex(VertexFormat $format): array
    {
        return match ($format) {
            VertexFormat::FLOAT => [1, GL_FLOAT, false],
            VertexFormat::FLOAT2 => [2, GL_FLOAT, false],
            VertexFormat::FLOAT3 => [3, GL_FLOAT, false],
            VertexFormat::FLOAT4 => [4, GL_FLOAT, false],
            VertexFormat::UBYTE4_NORMALIZED => [4, GL_UNSIGNED_BYTE, true],
        };
    }

    public static function divisor(VertexRate $rate): int
    {
        return match ($rate) {
            VertexRate::VERTEX => 0,
            VertexRate::INSTANCE => 1,
        };
    }

    public static function index(IndexFormat $format): int
    {
        return match ($format) {
            IndexFormat::UINT16 => GL_UNSIGNED_SHORT,
            IndexFormat::UINT32 => GL_UNSIGNED_INT,
        };
    }

    /** Bytes in one index. */
    public static function indexSize(IndexFormat $format): int
    {
        return match ($format) {
            IndexFormat::UINT16 => 2,
            IndexFormat::UINT32 => 4,
        };
    }

    public static function filter(SamplerFilter $filter): int
    {
        return match ($filter) {
            SamplerFilter::NEAREST => GL_NEAREST,
            SamplerFilter::LINEAR => GL_LINEAR,
        };
    }

    public static function address(SamplerAddress $address): int
    {
        return match ($address) {
            SamplerAddress::CLAMP_TO_EDGE => GL_CLAMP_TO_EDGE,
            SamplerAddress::REPEAT => GL_REPEAT,
            SamplerAddress::MIRRORED_REPEAT => GL_MIRRORED_REPEAT,
        };
    }

    /** The GLSL name of a stage's texture slot: vertex_texture_0, fragment_texture_0, and so on. */
    public static function textureName(ShaderStage $stage, int $slot): string
    {
        return strtolower($stage->name)."_texture_{$slot}";
    }

    /** The GLSL name of a stage's uniform block: vertex_uniforms_0, fragment_uniforms_0, and so on. */
    public static function uniformName(ShaderStage $stage, int $slot): string
    {
        return strtolower($stage->name)."_uniforms_{$slot}";
    }

    /** The texture unit of a stage's slot: the vertex stage's from unit 0, the fragment stage's from unit 16. */
    public static function unit(ShaderStage $stage, int $slot): int
    {
        return ($stage === ShaderStage::VERTEX ? 0 : 16) + $slot;
    }

    /** The uniform-buffer binding point of a stage's slot: the vertex stage's from 0, the fragment stage's from 12. */
    public static function binding(ShaderStage $stage, int $slot): int
    {
        return ($stage === ShaderStage::VERTEX ? 0 : 12) + $slot;
    }
}
