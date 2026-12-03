#version 410 core

// The fragment stage's texture 0, read with its sampler.

uniform sampler2D fragment_texture_0;

in vec2 uv;

out vec4 result;

void main() {
    result = texture(fragment_texture_0, uv);
}
