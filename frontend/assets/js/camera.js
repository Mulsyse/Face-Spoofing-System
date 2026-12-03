/* Pembungkus webcam. Pratinjau DICERMIN lewat CSS, tetapi frame yang dikirim ke
   server TIDAK dicermin (server mengasumsikan orientasi mentah kamera). */
(() => {
  'use strict';

  class Camera {
    constructor(video) {
      this.video = video;
      this.stream = null;
      this.canvas = document.createElement('canvas');
      this.maxWidth = 640;
    }

    get active() { return !!this.stream; }

    async start() {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        throw new Error('Browser tidak mendukung kamera, atau halaman tidak dibuka lewat http://localhost / HTTPS.');
      }
      try {
        this.stream = await navigator.mediaDevices.getUserMedia({
          video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' },
          audio: false,
        });
      } catch (e) {
        const map = {
          NotAllowedError: 'Izin kamera ditolak. Izinkan akses kamera pada browser lalu coba lagi.',
          NotFoundError: 'Kamera tidak ditemukan.',
          NotReadableError: 'Kamera sedang dipakai aplikasi lain.',
        };
        throw new Error(map[e.name] || 'Kamera tidak dapat diaktifkan.');
      }
      this.video.srcObject = this.stream;
      this.video.muted = true;
      this.video.playsInline = true;
      await this.video.play();
      for (let i = 0; i < 50 && !this.video.videoWidth; i++) await new Promise((r) => setTimeout(r, 100));
      if (!this.video.videoWidth) throw new Error('Kamera tidak memberikan gambar.');
    }

    stop() {
      if (this.stream) this.stream.getTracks().forEach((t) => t.stop());
      this.stream = null;
      this.video.srcObject = null;
    }

    /** Ambil satu frame sebagai data-URL JPEG (tidak dicermin). */
    capture(quality = 0.75) {
      const vw = this.video.videoWidth, vh = this.video.videoHeight;
      const scale = Math.min(1, this.maxWidth / vw);
      this.canvas.width = Math.round(vw * scale);
      this.canvas.height = Math.round(vh * scale);
      this.canvas.getContext('2d').drawImage(this.video, 0, 0, this.canvas.width, this.canvas.height);
      return this.canvas.toDataURL('image/jpeg', quality);
    }
  }

  window.FRAS = Object.assign(window.FRAS || {}, { Camera });
})();
