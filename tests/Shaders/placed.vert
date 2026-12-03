#version 410 core

// A vertex at its position, moved by its instance's offset. Vertex buffer 0 holds the positions, buffer 1 the offsets.
// Like every vertex stage the driver takes, it ends by negating gl_Position.y: a target's first row is then its top.

layout(location = 0) in vec2 position;
layout(location = 1) in vec2 offset;

void main() {
    gl_Position = vec4(position + offset, 0.0, 1.0);
    gl_Position.y = -gl_Position.y;
}
