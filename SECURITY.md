# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development; before 1.0 there is no response-time commitment.

## Security model

- A shader's code is the caller's, compiled by OpenGL when the shader is made and linked when the pipeline is made; a refusal comes back as a `GpuException` with OpenGL's own log.
- `upload()` and `pixels()` read the caller's memory at the address and length given, trusted as ext-opengl trusts an address. A length and an offset are multiples of four bytes, a stride is a whole number of pixels, and pixels must fit the texture at the place given.
- `read()` answers memory OpenGL maps from a pixel-pack buffer, owned by the `PixelMemory` it answers and unmapped when that goes.
- A context handed to `Gpu::target()` is ext-opengl's object; the driver knows it by its native handle and makes it current only for its own calls, putting back the context that was current.
