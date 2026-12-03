#version 410 core

// The color in the fragment stage's uniform block 0.

layout(std140) uniform fragment_uniforms_0 {
    vec4 color;
};

out vec4 result;

void main() {
    result = color;
}
