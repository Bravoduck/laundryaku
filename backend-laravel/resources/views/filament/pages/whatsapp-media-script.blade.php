<script data-navigate-once>
    window.waMediaComposer = () => ({
        composing: false, attachmentsOpen: false, viewer: null, previewUrl: null, attachmentName: '', attachmentKind: '', attachmentSize: 0,
        uploading: false, uploadProgress: 0, attachmentReady: false, mediaError: '', sending: false, uploadVersion: 0,
        recording: false, startingRecording: false, recorder: null, microphone: null, chunks: [], recordSeconds: 0,
        recordingTimer: null, recordingStarted: 0, cancelCapture: false,
        canReply() { return this.$wire.composerEnabled; },
        connectedDevice() { return this.$wire.connection.state === 'connected'; },
        mediaAvailable() { return this.$wire.canSendMedia && this.$wire.connection.media_supported !== false; },
        busyComposer() { return this.uploading || this.sending || this.startingRecording; },
        formatSize(bytes) { return bytes < 1048576 ? Math.ceil(bytes / 1024) + ' KB' : (bytes / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB'; },
        formatSeconds(n) { return Math.floor(n / 60) + ':' + String(n % 60).padStart(2, '0'); },
        clearPreview() {
            if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
            this.previewUrl = null; this.attachmentName = ''; this.attachmentKind = ''; this.attachmentSize = 0;
            this.attachmentReady = false; this.uploadProgress = 0;
        },
        async chooseFile(mode) {
            this.attachmentsOpen = false;
            if (!this.canReply() || !this.mediaAvailable() || this.busyComposer() || this.recording) return;
            const input = this.$refs[mode + 'Input'];
            input.value = ''; input.click();
        },
        async attachFile(file, mode) {
            if (!file || !this.canReply() || this.busyComposer()) return;
            if (!this.mediaAvailable()) { this.mediaError = 'Layanan media perlu dimuat ulang. Mulai ulang gateway WhatsApp lalu muat ulang halaman.'; return; }
            if (file.size > 64 * 1024 * 1024 || !file.size) { this.mediaError = 'Pilih berkas berukuran 1 byte sampai 64 MB.'; return; }
            const selected = this.$wire.selectedId;
            const version = ++this.uploadVersion;
            this.mediaError = ''; this.clearPreview(); this.uploading = true;
            this.attachmentName = mode === 'voice' ? 'Pesan suara' : file.name;
            this.attachmentSize = file.size;
            this.attachmentKind = mode === 'voice' ? 'voice' : (mode === 'sticker' ? 'image' : (mode === 'document' ? 'document' : file.type.split('/')[0]));
            this.previewUrl = URL.createObjectURL(file);
            try {
                await this.$wire.prepareAttachment(mode, selected, mode === 'voice' ? Math.min(600, (performance.now() - this.recordingStarted) / 1000) : null);
                if (version !== this.uploadVersion || selected !== this.$wire.selectedId) return;
                await new Promise((resolve, reject) => this.$wire.upload('attachment', file, resolve,
                    () => reject(new Error('upload')), event => { this.uploadProgress = event.detail.progress; }));
                if (version === this.uploadVersion && selected === this.$wire.selectedId) this.attachmentReady = true;
            } catch {
                if (version === this.uploadVersion) { this.clearPreview(); this.mediaError = 'Unggahan belum berhasil. Periksa koneksi dan pilih kembali berkas.'; }
            } finally { if (version === this.uploadVersion) this.uploading = false; this.$nextTick(() => this.resizeComposer()); }
        },
        async removeAttachment() {
            ++this.uploadVersion; this.uploading = false; this.clearPreview(); this.mediaError = '';
            this.$wire.cancelUpload('attachment');
            await this.$wire.discardAttachment();
        },
        async sendComposer() {
            if (!this.canReply() || !this.connectedDevice() || this.busyComposer() || this.recording
                || (!this.$wire.body.trim() && !this.attachmentReady)) return;
            if (this.attachmentReady && !this.mediaAvailable()) { this.mediaError = 'Layanan media belum siap. Muat ulang gateway WhatsApp sebelum mengirim lampiran.'; return; }
            this.sending = true;
            try { await this.$wire.send(); }
            catch { this.mediaError = 'Koneksi ke panel terputus. Draf tetap tersedia. Periksa riwayat pesan sebelum mencoba kirim kembali.'; }
            finally { this.sending = false; this.$nextTick(() => this.resizeComposer()); }
        },
        async startRecording() {
            if (!this.canReply() || !this.connectedDevice() || !this.mediaAvailable() || this.busyComposer() || this.recording || this.attachmentName) return;
            this.mediaError = '';
            if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) {
                this.mediaError = 'Rekaman memerlukan browser yang mendukung mikrofon dan koneksi HTTPS atau localhost.'; return;
            }
            const selected = this.$wire.selectedId;
            this.startingRecording = true; this.cancelCapture = false;
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true }, video: false });
                if (this.disposed || this.cancelCapture || selected !== this.$wire.selectedId || !this.canReply()) { stream.getTracks().forEach(track => track.stop()); return; }
                this.microphone = stream;
                const mime = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4'].find(type => MediaRecorder.isTypeSupported(type));
                this.recorder = new MediaRecorder(stream, mime ? { mimeType: mime, audioBitsPerSecond: 96000 } : undefined);
                this.chunks = []; this.recordSeconds = 0;
                this.recorder.ondataavailable = event => { if (event.data.size) this.chunks.push(event.data); };
                this.recorder.onstop = () => {
                    const cancelled = this.cancelCapture || this.disposed || selected !== this.$wire.selectedId;
                    const type = this.recorder?.mimeType || 'audio/webm';
                    const blob = new Blob(this.chunks, { type }); this.chunks = []; this.releaseMicrophone();
                    if (!cancelled && blob.size) {
                        const extension = type.includes('mp4') ? 'm4a' : (type.includes('ogg') ? 'ogg' : 'webm');
                        this.attachFile(new File([blob], 'pesan-suara.' + extension, { type }), 'voice');
                    }
                };
                this.recorder.onerror = () => { this.cancelRecording(); this.mediaError = 'Rekaman terhenti. Silakan rekam kembali.'; };
                this.recorder.start(250); this.recording = true; this.recordingStarted = performance.now();
                this.recordingTimer = setInterval(() => { this.recordSeconds = Math.floor((performance.now() - this.recordingStarted) / 1000); if (this.recordSeconds >= 600) this.finishRecording(); }, 250);
            } catch (error) {
                this.releaseMicrophone();
                this.mediaError = error.name === 'NotAllowedError' ? 'Izinkan akses mikrofon di browser untuk merekam pesan suara.' : 'Mikrofon belum tersedia. Periksa perangkat lalu coba lagi.';
            } finally { this.startingRecording = false; }
        },
        releaseMicrophone() { clearInterval(this.recordingTimer); this.microphone?.getTracks().forEach(track => track.stop()); this.microphone = null; this.recording = false; },
        finishRecording() { if (this.recorder?.state === 'recording') this.recorder.stop(); this.releaseMicrophone(); },
        cancelRecording() { this.cancelCapture = true; this.finishRecording(); },
        resetMedia() { ++this.uploadVersion; this.cancelRecording(); this.clearPreview(); this.uploading = false; this.mediaError = ''; this.attachmentsOpen = false; },
        cleanupMedia() { this.resetMedia(); this.recorder = null; },
    });
</script>
