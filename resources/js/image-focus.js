// Picks the point of an image a cover-cropped frame keeps in view, as whole percentages of its width and height. A click
// puts the clicked part of the image at that point; a drag moves the image under the frame. Arrow keys nudge it.
export function registerImageFocus(Alpine) {
    Alpine.data('imageFocus', (config) => ({
        x: config.x,
        y: config.y,
        drag: null, // { startX, startY, x, y, moved }

        get position() {
            return `${this.x}% ${this.y}%`;
        },

        // How far the image overflows the frame, in pixels, along each axis, with object-fit: cover.
        overflow() {
            const frame = this.$refs.frame.getBoundingClientRect();
            const img = this.$refs.image;
            if (!img.naturalWidth || !img.naturalHeight) {
                return { frame, width: frame.width, height: frame.height, x: 0, y: 0 };
            }
            const scale = Math.max(frame.width / img.naturalWidth, frame.height / img.naturalHeight);
            const width = img.naturalWidth * scale;
            const height = img.naturalHeight * scale;

            return { frame, width, height, x: width - frame.width, y: height - frame.height };
        },

        clamp(value) {
            return Math.min(100, Math.max(0, Math.round(value)));
        },

        down(event) {
            this.$refs.frame.setPointerCapture(event.pointerId);
            this.drag = { startX: event.clientX, startY: event.clientY, x: this.x, y: this.y, moved: false };
        },

        move(event) {
            if (!this.drag) {
                return;
            }
            const dx = event.clientX - this.drag.startX;
            const dy = event.clientY - this.drag.startY;
            if (!this.drag.moved && Math.hypot(dx, dy) < 4) {
                return;
            }
            this.drag.moved = true;
            const size = this.overflow();
            // Moving the image right shows more of its left side, so the position goes down.
            if (size.x > 0) {
                this.x = this.clamp(this.drag.x - (dx / size.x) * 100);
            }
            if (size.y > 0) {
                this.y = this.clamp(this.drag.y - (dy / size.y) * 100);
            }
        },

        up(event) {
            if (this.drag && !this.drag.moved) {
                // The clicked pixel, as a share of the whole image, becomes the focus point.
                const size = this.overflow();
                const left = event.clientX - size.frame.left + (size.x * this.x) / 100;
                const top = event.clientY - size.frame.top + (size.y * this.y) / 100;
                this.x = this.clamp((left / size.width) * 100);
                this.y = this.clamp((top / size.height) * 100);
            }
            this.drag = null;
        },

        nudge(dx, dy) {
            this.x = this.clamp(this.x + dx);
            this.y = this.clamp(this.y + dy);
        },
    }));
}
