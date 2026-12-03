---
type: Module
title: Driver
description: The 'opengl' GPU driver on topside's GPU contracts - OpenGLDriver, a device for each context and what it makes, the recorded render pass, the copy pass, the swap target over a lent context, the slot names and the orientation rule of its GLSL, the suite's shaders, and what was measured.
resource: src/
tags: [opengl, opengl-es, gpu]
status: draft
generated: { by: claude-sonnet/5.5, at: 2026-12-03T05:20:37Z }
sources:
  - id: driver
    resource: src/OpenGLDriver.php
    title: OpenGLDriver
  - id: context
    resource: src/OpenGLContext.php
    title: OpenGLContext
  - id: device
    resource: src/OpenGLDevice.php
    title: OpenGLDevice
  - id: pass
    resource: src/OpenGLRenderPass.php
    title: OpenGLRenderPass
  - id: copy
    resource: src/OpenGLCopyPass.php
    title: OpenGLCopyPass
  - id: target
    resource: src/OpenGLSwapTarget.php
    title: OpenGLSwapTarget
---

# The pieces

| Piece | What it is |
|---|---|
| `OpenGLDriver` | registered as `opengl` with `Gpu::extend()` from `VenusianOpenGLServiceProvider`; checks ext-opengl's sampler objects, instanced draws and `GL_LESS` when it is made; its own device on a context of its own; takes `CGLContextObj` on macOS and `EGLContext` on Linux[^driver] |
| `OpenGLCglContext`, `OpenGLEglContext` | the context a device's calls run on: made current around each call, the one that was current put back after[^context] |
| `OpenGLDevice` | a device on one context; makes `OpenGLTexture`, `OpenGLBuffer`, `OpenGLSampler`, `OpenGLShader` and `OpenGLPipeline`; `commands()`; `read()`[^device] |
| `OpenGLCommands` | a batch; `submit()` flushes the context |
| `OpenGLRenderPass` | a pass recorded and run at `end()`[^pass] |
| `OpenGLCopyPass` | copies run as they are called[^copy] |
| `OpenGLSwapTarget` | a lent context and what it draws to[^target] |
| `OpenGLFormats` | each case of topside's GPU enums as OpenGL names it, and each slot's name, unit and binding point |

# A device for each context

* **The driver's own:** on macOS a CGL context with `kCGLPFAOpenGLProfile` `kCGLOGLPVersion_GL4_Core` and `kCGLPFAAccelerated`; on Linux an EGL context on Mesa's surfaceless display with OpenGL ES 3.0. No drawable: every target is a framebuffer of the driver's. `Gpu::device()` answers the device on it.
* **A lent one:** `Gpu::target($context)` answers a target whose device is on the lent context. On macOS the place is the context, known by `pointer()`; on Linux it is the context with the surface current with it, read when it is lent, and the context must be the current one. Targets are kept weakly by that handle.
* **Around each call** the device makes its context current and puts back the context that was current. A wrapper whose `pointer()` is 0 is released: its context is gone, and a `release()` then calls nothing.

# The device

* **Formats:** both formats of color are stored as `GL_RGBA8`; the byte order is the one pixels are copied in and read in (`GL_RGBA`, or `GL_BGRA` on desktop OpenGL and `GL_BGRA_EXT` on OpenGL ES with EXT_texture_format_BGRA8888). `DEPTH_STENCIL` is `GL_DEPTH24_STENCIL8`. `renders()` answers true for the three, `BGRA8` on OpenGL ES only with that extension.
* **A texture** of one sample of color is an OpenGL texture. One of `DEPTH_STENCIL` or of more than one sample is a renderbuffer, never sampled or read.
* **`samples()`** is `GL_MAX_SAMPLES` for every format: OpenGL 4.1 core has no query for one format.
* **`reads()`:** desktop OpenGL reads a color texture in either byte order, OpenGL ES in RGBA only; a stencil texture is not read.
* **No compute:** neither OpenGL 4.1 core nor OpenGL ES 3.0 has compute shaders.
* **A shader** is the source in the context's language, compiled when the shader is made. GLSL's entry point is `main`; code naming another is refused. A refusal is `GpuException::shaderRefused()` with the compile log.
* **A pipeline** is linked in `pipeline()`, and each slot is bound by its name then, once: a texture slot's sampler to its unit (`glUniform1i`), a uniform block to its binding point (`glUniformBlockBinding`). A refusal is `GpuException::pipelineRefused()` with the link log. Each pipeline has a vertex array of its own.
* **`read()`** reads the texture into a pixel-pack buffer with `glReadPixels`, rows of width × 4 bytes, and maps it (`glMapBufferRange`); the `PixelMemory` it answers is owned by an `OpenGLReadMemory` that unmaps and deletes the buffer when it goes. Nothing is flipped: by the orientation rule below, the first row in memory is the top.

# Slots and orientation

**The orientation rule of the driver's GLSL: every vertex stage ends by negating `gl_Position.y`.** OpenGL has no call for topside's orientation on either platform the driver is built for; with this line +Y of clip space is up, a target's first row is its top, and the texture coordinate (0, 0) is the first texel of the first row, in a texture uploaded and one drawn into alike. Negating y mirrors winding, so the front face topside names, counter-clockwise as seen on the target with its first row at the top, is OpenGL's clockwise: the pass sets `glFrontFace(GL_CW)`. There is no culling.

| What a shader binds | Its name in GLSL | Bound at |
|---|---|---|
| texture slot n of the vertex stage, with its sampler | `vertex_texture_n` | texture unit n |
| texture slot n of the fragment stage, with its sampler | `fragment_texture_n` | texture unit 16 + n |
| uniform-block slot n of the vertex stage | `vertex_uniforms_n`, `std140` | binding point n |
| uniform-block slot n of the fragment stage | `fragment_uniforms_n`, `std140` | binding point 12 + n |
| a vertex attribute | `layout(location = n)`, the attribute's location | |

The language is `glsl` on macOS, at `#version 410 core`, and `essl` on Linux, at `#version 300 es`. A uniform block is filled from the string given (`glBufferData` into a buffer the device keeps at that binding point, then `glBindBufferRange`).

# The passes

* **Another device's handles are refused** with `GpuException::anotherDevice()`: a pipeline's two shaders; the pass's textures in `render()`; the pipeline, buffers, textures and samplers a pass binds; the buffer or texture a copy writes.
* **A render pass is recorded and run at `end()`.** Each call is checked when it is made; `end()` makes the context current once, binds a framebuffer over the color target and the stencil target, clears what the load actions say, runs the calls in order, blits a multisampled target into its resolve texture (`glBlitFramebuffer`), checks `glGetError` and puts the context back. `pipeline()` refuses a pipeline for a pass of another color format, sample count or stencil, by `GpuException::pipelineNotForPass()`. A scissor is cut to the target. A viewport is in whole pixels: OpenGL's `glViewport` takes integers, so each number is rounded. The stencil's one comparison, masks and reference are `glStencilFunc` and `glStencilMask`; its faces `glStencilOpSeparate`. `drawIndexed()` folds its first index into the index buffer's offset.
* **A copy pass** runs each copy when it is called: `upload()` is `glBufferSubData` from the caller's address; `pixels()` is `glTexSubImage2D` with the memory's stride as `GL_UNPACK_ROW_LENGTH`, in pixels.

# The swap target

`present()` refuses a texture of another device or format (`RGBA8`), and answers false when the lent context's default framebuffer is `GL_FRAMEBUFFER_UNDEFINED`: it has no image. On Linux it reads the surface's height (`eglQuerySurface`, `EGL_HEIGHT`), copies what fits of the texture into the back buffer flipped once, its first row at the window's top (`glBlitFramebuffer` from (0, 0, w, h) to (0, H, w, H − h)), and swaps (`eglSwapBuffers`); this path is written and not yet run. On macOS no call ext-opengl binds answers a lent CGL context's drawable size, so a context with an image to give is refused with a `GpuException` naming that question, which the first OpenGL presenting probe settles. No suite presents.

# Shaders

| File | Language | Belongs to | Compiled |
|---|---|---|---|
| `tests/Shaders/placed.vert` | GLSL 4.10 core (`glsl`) | the test suite | by OpenGL, when the shader is made |
| `tests/Shaders/covering.vert` | GLSL 4.10 core (`glsl`) | the test suite | by OpenGL, when the shader is made |
| `tests/Shaders/solid.frag` | GLSL 4.10 core (`glsl`) | the test suite | by OpenGL, when the shader is made |
| `tests/Shaders/sampled.frag` | GLSL 4.10 core (`glsl`) | the test suite | by OpenGL, when the shader is made |

`placed`: a vertex at its position plus its instance's offset, attributes 0 and 1. `covering`: one triangle over the target with texture coordinates. `solid`: the color in the fragment stage's uniform block 0. `sampled`: the fragment stage's texture slot 0 with its sampler.

# Measured

`read()` of a whole 1024 × 768 `RGBA8` texture: best 0.216 ms, median 0.310 ms of 50, zhp with pcov off, on the driver's own CGL context.

[^driver]: src/OpenGLDriver.php
[^context]: src/OpenGLContext.php
[^device]: src/OpenGLDevice.php
[^pass]: src/OpenGLRenderPass.php
[^copy]: src/OpenGLCopyPass.php
[^target]: src/OpenGLSwapTarget.php
