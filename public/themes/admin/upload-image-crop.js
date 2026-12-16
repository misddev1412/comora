window.queueUploadedImageCrops = (element, uploader, watch) => {
    const pending = new Set();
    const croppedFiles = new WeakSet();

    function openNext() {
        if (uploader.isEditorOpen || uploader.editingFileId || !uploader.pond) return;

        for (const id of pending) {
            pending.delete(id);
            const item = uploader.pond.getFile(id);
            if (item) {
                uploader.loadEditor(item.file);
                return;
            }
        }
    }

    element.addEventListener('FilePond:initfile', () => {
        const pond = uploader.pond;
        const addFile = pond.addFile;
        pond.addFile = (source, ...options) => {
            // The editor inserts its generated File through addFile before closing.
            if (uploader.isEditorOpen && source instanceof File) croppedFiles.add(source);
            return addFile(source, ...options);
        };
    }, { once: true });

    element.addEventListener('FilePond:processfile', ({ detail: { error, file } }) => {
        if (error || !file?.fileType?.startsWith('image/') || croppedFiles.has(file.source)) return;

        pending.add(file.id);
        openNext();
    });

    element.addEventListener('FilePond:removefile', ({ detail: { file } }) => {
        pending.delete(file?.id);
    });

    watch('isEditorOpen', (open) => {
        if (!open) openNext();
    });
};
