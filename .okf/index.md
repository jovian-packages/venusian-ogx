---
okf_version: "0.2"
---

# jovian/venusian-opengl

* [Driver](architecture/driver.md) - the 'opengl' GPU driver on topside's GPU contracts: a device for each context and what it makes, the recorded render pass, the copy pass, the swap target over a lent context, the slot names and the orientation rule of its GLSL, the suite's shaders, and what was measured.

# Runbooks

* [Testing](runbooks/testing.md) - on the card in a context with no window, pixels read through ext-posi, one test file at a time; nothing presents on glass.

# Deprecated

* [Engine](architecture/engine.md) - OpenGLContext of the earlier engine: framebuffers, rasterizer, painter and raycaster on Topside; resolve when read; convex fast path; frames shown through an NSOpenGLView of its own.
