/** Visor clínico: zoom, rotación y comparación antes/después (pestaña Galería). */
document.addEventListener('alpine:init', () => {
    Alpine.data('patientImagingViewer', (items) => ({
        open: false,
        compareMode: false,
        primaryId: null,
        secondaryId: null,
        zoom: 1,
        rotate: 0,
        secondaryZoom: 1,
        secondaryRotate: 0,
        items: items ?? [],

        get primary() {
            return this.items.find((item) => item.id === this.primaryId) ?? null;
        },

        get secondary() {
            return this.items.find((item) => item.id === this.secondaryId) ?? null;
        },

        openViewer(fileId) {
            this.primaryId = fileId;
            this.secondaryId = null;
            this.compareMode = false;
            this.resetTransforms();
            this.open = true;
        },

        toggleCompare() {
            this.compareMode = ! this.compareMode;
            if (this.compareMode && ! this.secondaryId) {
                const fallback = this.items.find((item) => item.id !== this.primaryId && item.preview);
                this.secondaryId = fallback?.id ?? null;
            }
        },

        closeViewer() {
            this.open = false;
            this.compareMode = false;
            this.primaryId = null;
            this.secondaryId = null;
            this.resetTransforms();
        },

        resetTransforms() {
            this.zoom = 1;
            this.rotate = 0;
            this.secondaryZoom = 1;
            this.secondaryRotate = 0;
        },

        zoomIn(which = 'primary') {
            if (which === 'secondary') {
                this.secondaryZoom = Math.min(3, Math.round((this.secondaryZoom + 0.2) * 10) / 10);

                return;
            }

            this.zoom = Math.min(3, Math.round((this.zoom + 0.2) * 10) / 10);
        },

        zoomOut(which = 'primary') {
            if (which === 'secondary') {
                this.secondaryZoom = Math.max(0.4, Math.round((this.secondaryZoom - 0.2) * 10) / 10);

                return;
            }

            this.zoom = Math.max(0.4, Math.round((this.zoom - 0.2) * 10) / 10);
        },

        rotateLeft(which = 'primary') {
            if (which === 'secondary') {
                this.secondaryRotate = (this.secondaryRotate - 90 + 360) % 360;

                return;
            }

            this.rotate = (this.rotate - 90 + 360) % 360;
        },

        rotateRight(which = 'primary') {
            if (which === 'secondary') {
                this.secondaryRotate = (this.secondaryRotate + 90) % 360;

                return;
            }

            this.rotate = (this.rotate + 90) % 360;
        },
    }));
});
