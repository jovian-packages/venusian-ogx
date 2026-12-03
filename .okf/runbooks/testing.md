---
type: Runbook
title: Testing
description: On the card in a context with no window, pixels read through ext-posi, one test file at a time; nothing presents on glass.
resource: tests/
tags: [opengl, pest]
status: draft
generated: { by: claude-sonnet/5.5, at: 2026-12-03T05:20:37Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: card
    resource: tests/Support/card.php
    title: tests/Support/card.php
---

# Steps

* `tests/Pest.php` gives every test a framework core with topside and this package registered, `opengl` named in `gpu.default`. A machine that makes no OpenGL context skips the suite.
* Every test draws on the card in the driver's own context, with no window. A second context of the driver's own stands for one a window's owner lends (`lentContext()`): its device is another device, and `present()` into it answers false, since it has no image. Pixels are read at chosen points: `pixel()` copies one pixel of `read()`'s memory into memory ext-posi holds (`memcpy`) and reads it there. Vertices and pixels a test hands over are written by ext-posi (`posi_mem_alloc`, `posi_mem_write`) and freed after the test. A test that needs ext-posi is skipped, naming it, where it is not loaded.
* The suite's shaders are in `tests/Shaders`; see [Driver](/architecture/driver.md).
* Workbench, never the repo root: copy the package without `vendor/`, `.git`, lock files and the deprecated folders beside a `git archive` of topside, versioned `0.11.99`, and a link to the framework; add both as path repositories and `composer update`.
* A change is checked by the one test file it touches: `XDEBUG_MODE=off zhp -d pcov.enabled=0 -d memory_limit=128M vendor/bin/pest tests/Unit/<File>.php`.
* After: delete the workbench. The repo keeps no `vendor/` and no lock file.
