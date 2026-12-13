import Chart from 'chart.js/auto';

/* ════════ ACCENT PALETTE ════════ */
// Didefinisikan sekali di resources/views/layouts/partials/head.blade.php
// (dipakai juga oleh skrip anti-flash sebelum CSS/JS dimuat).
const accentPalette = window.PABALU_ACCENTS ?? [
    { id: 'pabalu', label: 'Pabalu', ac: '#E30100', ac2: '#FF5A36', rgb: '227,1,0' },
];

const storage = {
    get(key, fallback) {
        try { return localStorage.getItem(key) ?? fallback; } catch { return fallback; }
    },
    set(key, value) {
        try { localStorage.setItem(key, value); } catch { /* storage tidak tersedia */ }
    },
};

function applyAccent(id) {
    const c = accentPalette.find((x) => x.id === id) ?? accentPalette[0];
    const root = document.documentElement.style;
    root.setProperty('--ac', c.ac);
    root.setProperty('--ac2', c.ac2);
    root.setProperty('--ac-rgb', c.rgb);
    root.setProperty('--ac-lt', `rgba(${c.rgb},.14)`);
    root.setProperty('--ac-lt2', `rgba(${c.rgb},.08)`);
    return c;
}

function applyTheme(theme) {
    document.documentElement.classList.toggle('light', theme === 'light');
}

/**
 * Terapkan ulang tema & aksen yang tersimpan.
 *
 * Diperlukan karena wire:navigate menyalin atribut <html> dari halaman baru
 * (yang dirender server tanpa class "light" / style aksen), sehingga pilihan
 * pengguna akan hilang setiap pindah halaman bila tidak diterapkan ulang.
 */
function applySavedPreferences() {
    applyTheme(storage.get('pabalu-theme', 'dark'));
    applyAccent(storage.get('pabalu-accent', 'pabalu'));
}

document.addEventListener('livewire:navigating', (e) => {
    // Dijalankan tepat setelah halaman ditukar, sebelum dirender → tidak berkedip.
    e.detail?.onSwap?.(applySavedPreferences);
});
document.addEventListener('livewire:navigated', applySavedPreferences);

/* ════════ TOAST ════════ */
function toast(type, msg) {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const icons = { success: 'fa-circle-check', error: 'fa-circle-xmark', info: 'fa-circle-info' };
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    const icon = document.createElement('i');
    icon.className = `fa-solid ${icons[type] || icons.info} ti`;
    icon.style.cssText = 'font-size:16px;flex-shrink:0';
    const text = document.createElement('span');
    text.textContent = msg;
    el.append(icon, text);
    container.appendChild(el);
    setTimeout(() => { el.style.opacity = '0'; }, 2700);
    setTimeout(() => el.remove(), 3000);
}

window.Pabalu = { accentPalette, toast };
window.addEventListener('toast', (e) => toast(e.detail?.type ?? 'info', e.detail?.message ?? ''));

/* ════════ ALPINE ════════ */
document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    /**
     * Animasi panel merek di halaman login/daftar: item pesanan muncul satu per satu,
     * total dihitung naik, cap LUNAS, lalu berulang. Menghormati prefers-reduced-motion.
     */
    Alpine.data('pabaluLoginShowcase', () => ({
        items: [
            { name: 'Kopi Susu Aren', qty: 2, price: 18000, icon: 'fa-mug-hot' },
            { name: 'Nasi Goreng Spesial', qty: 1, price: 28000, icon: 'fa-bowl-food' },
            { name: 'Air Mineral', qty: 1, price: 5000, icon: 'fa-bottle-water' },
        ],
        words: ['cepat.', 'rapi.', 'terkendali.', 'untung.'],
        bars: [35, 55, 42, 68, 50, 78, 92],
        step: 0,
        paid: false,
        hold: 0,
        wordIndex: 0,
        total: 0,
        timers: [],

        get target() {
            return this.items.slice(0, this.step).reduce((sum, item) => sum + item.qty * item.price, 0);
        },

        rupiah(value) {
            return 'Rp ' + Math.round(value).toLocaleString('id-ID');
        },

        init() {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                this.step = this.items.length;
                this.total = this.target;
                this.paid = true;
                return;
            }
            this.timers.push(setInterval(() => this.tick(), 1100));
            this.timers.push(setInterval(() => { this.wordIndex = (this.wordIndex + 1) % this.words.length; }, 2400));
            this.timers.push(setInterval(() => {
                // Total "berjalan" mendekati target agar terlihat seperti sedang dihitung.
                const diff = this.target - this.total;
                this.total = Math.abs(diff) < 500 ? this.target : this.total + diff * 0.25;
            }, 40));
        },

        tick() {
            if (this.step < this.items.length) {
                this.step++;
            } else if (! this.paid) {
                this.paid = true;
                this.hold = 0;
            } else if (++this.hold >= 3) {
                this.paid = false;
                this.step = 0;
            }
        },

        destroy() {
            this.timers.forEach(clearInterval);
        },
    }));

    /**
     * Atur foto sebelum diunggah: geser (drag / sentuh), zoom (slider, scroll, cubit dua jari),
     * lalu dipotong persegi di browser menjadi JPEG dan diunggah ke properti Livewire `property`.
     * Hasil foto selalu persegi sehingga tampil konsisten dari foto portrait maupun landscape.
     */
    Alpine.data('photoCropper', (property = 'photo', outputSize = 800) => ({
        open: false,
        busy: false,
        src: null,
        img: null,
        frame: 0,
        base: 1,
        zoom: 1,
        x: 0,
        y: 0,
        pointers: new Map(),
        gesture: null,

        pick() {
            this.$refs.file.click();
        },

        choose(event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (! file) return;
            if (! file.type.startsWith('image/')) {
                toast('error', 'File harus berupa gambar (JPG atau PNG).');
                return;
            }

            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => {
                this.img = img;
                this.src = url;
                this.open = true;
                // Tunggu modal tampil agar ukuran frame bisa diukur.
                requestAnimationFrame(() => this.$nextTick(() => this.reset()));
            };
            img.onerror = () => {
                URL.revokeObjectURL(url);
                toast('error', 'Gambar tidak bisa dibaca. Coba format JPG atau PNG.');
            };
            img.src = url;
        },

        get scale() {
            return this.base * this.zoom;
        },

        get imageStyle() {
            if (! this.img) return '';
            const w = this.img.naturalWidth * this.scale;
            const h = this.img.naturalHeight * this.scale;

            return `width:${w}px;height:${h}px;transform:translate(${this.x}px,${this.y}px)`;
        },

        reset() {
            this.frame = this.$refs.frame.clientWidth;
            // Skala minimum: foto selalu menutupi seluruh frame persegi.
            this.base = Math.max(this.frame / this.img.naturalWidth, this.frame / this.img.naturalHeight);
            this.zoom = 1;
            this.x = (this.frame - this.img.naturalWidth * this.scale) / 2;
            this.y = (this.frame - this.img.naturalHeight * this.scale) / 2;
        },

        clamp() {
            const w = this.img.naturalWidth * this.scale;
            const h = this.img.naturalHeight * this.scale;
            this.x = Math.min(0, Math.max(this.frame - w, this.x));
            this.y = Math.min(0, Math.max(this.frame - h, this.y));
        },

        setZoom(value) {
            const before = this.scale;
            const center = this.frame / 2;
            const imageX = (center - this.x) / before;
            const imageY = (center - this.y) / before;

            this.zoom = Math.min(4, Math.max(1, value));
            this.x = center - imageX * this.scale;
            this.y = center - imageY * this.scale;
            this.clamp();
        },

        down(event) {
            event.currentTarget.setPointerCapture?.(event.pointerId);
            this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            this.startGesture();
        },

        move(event) {
            if (! this.pointers.has(event.pointerId) || ! this.gesture) return;
            this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            const points = [...this.pointers.values()];

            if (points.length >= 2 && this.gesture.distance) {
                const distance = Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y);
                this.setZoom(this.gesture.zoom * distance / this.gesture.distance);
            } else if (points.length === 1) {
                this.x = this.gesture.x + points[0].x - this.gesture.px;
                this.y = this.gesture.y + points[0].y - this.gesture.py;
                this.clamp();
            }
        },

        up(event) {
            this.pointers.delete(event.pointerId);
            this.startGesture();
        },

        startGesture() {
            const points = [...this.pointers.values()];
            this.gesture = points.length === 0 ? null : {
                px: points[0].x,
                py: points[0].y,
                x: this.x,
                y: this.y,
                zoom: this.zoom,
                distance: points.length >= 2 ? Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y) : 0,
            };
        },

        wheel(event) {
            this.setZoom(this.zoom - event.deltaY * 0.0015);
        },

        close() {
            this.open = false;
            this.pointers.clear();
            this.gesture = null;
            if (this.src) URL.revokeObjectURL(this.src);
            this.src = null;
            this.img = null;
        },

        apply() {
            const canvas = document.createElement('canvas');
            canvas.width = outputSize;
            canvas.height = outputSize;
            const context = canvas.getContext('2d');
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, outputSize, outputSize);
            context.imageSmoothingQuality = 'high';
            context.drawImage(this.img, -this.x / this.scale, -this.y / this.scale, this.frame / this.scale, this.frame / this.scale, 0, 0, outputSize, outputSize);

            this.busy = true;
            canvas.toBlob((blob) => {
                if (! blob) {
                    this.busy = false;
                    toast('error', 'Foto gagal diproses. Coba gambar lain.');
                    return;
                }
                const file = new File([blob], 'menu.jpg', { type: 'image/jpeg' });
                this.$wire.upload(property, file,
                    () => { this.busy = false; this.close(); },
                    () => { this.busy = false; toast('error', 'Gagal mengunggah foto. Periksa koneksi lalu coba lagi.'); });
            }, 'image/jpeg', 0.88);
        },
    }));

    /**
     * Input nominal rupiah (<x-money-input>). Layar menampilkan "25.000", properti Livewire `name`
     * menerima angka polos "25000" ("" bila kosong). Kursor dijaga tetap di posisi angka yang diketik.
     */
    Alpine.data('moneyInput', (name, { live = false, debounce = 150, negative = false } = {}) => {
        const raw = (value) => {
            const text = String(value ?? '').split(',')[0];
            const digits = text.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
            const minus = negative && text.trim().startsWith('-') ? '-' : '';

            return digits === '' ? minus : minus + digits;
        };
        const format = (value) => {
            const plain = raw(value);
            const minus = plain.startsWith('-') ? '-' : '';
            const digits = plain.replace('-', '');

            return minus + digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        };
        let timer = null;

        return {
            sync() {
                const value = this.$wire.$get(name);
                const input = this.$refs.input;
                if (raw(input.value) !== raw(value)) {
                    input.value = format(value);
                }
            },

            type(event) {
                const input = event.target;
                const caret = input.selectionStart ?? input.value.length;
                const kept = input.value.slice(0, caret).replace(negative ? /[^\d-]/g : /\D/g, '').length;
                const formatted = format(input.value);
                input.value = formatted;

                let position = 0;
                for (let seen = 0; position < formatted.length && seen < kept; position++) {
                    if (/[\d-]/.test(formatted[position])) seen++;
                }
                input.setSelectionRange(position, position);

                const value = raw(formatted);
                this.$wire.$set(name, value === '-' ? '' : value, false);
                if (live) {
                    clearTimeout(timer);
                    timer = setTimeout(() => this.$wire.$commit(), debounce);
                }
            },
        };
    });

    Alpine.store('ui', {
        sidebarOpen: false,
        theme: storage.get('pabalu-theme', 'dark'),
        accent: storage.get('pabalu-accent', 'pabalu'),

        toggleSidebar() { this.sidebarOpen = !this.sidebarOpen; },
        closeSidebar() { this.sidebarOpen = false; },

        setTheme(theme) {
            this.theme = theme;
            applyTheme(theme);
            storage.set('pabalu-theme', theme);
            window.dispatchEvent(new CustomEvent('pabalu:theme-changed'));
        },

        setAccent(id) {
            const c = applyAccent(id);
            this.accent = c.id;
            storage.set('pabalu-accent', c.id);
            window.dispatchEvent(new CustomEvent('pabalu:theme-changed'));
            toast('success', `Warna diubah ke ${c.label}`);
        },
    });

    /**
     * Grafik penjualan (line chart) yang mengikuti tema & warna aksen.
     * @param {Record<string, {labels: string[], data: number[]}>} datasets
     */
    Alpine.data('salesChart', (datasets, initial = Object.keys(datasets)[0]) => {
        // Instance Chart sengaja TIDAK disimpan di state reaktif Alpine:
        // proxy Alpine merusak internal Chart.js.
        let chart = null;
        let onTheme = null;

        return {
            period: initial,

            init() {
                this.build();
                onTheme = () => this.build();
                window.addEventListener('pabalu:theme-changed', onTheme);
            },

            destroy() {
                window.removeEventListener('pabalu:theme-changed', onTheme);
                chart?.destroy();
                chart = null;
            },

            setPeriod(p) {
                this.period = p;
                this.build();
            },

            build() {
                const d = datasets[this.period];
                const css = getComputedStyle(document.documentElement);
                const v = (name) => css.getPropertyValue(name).trim();
                const isDark = !document.documentElement.classList.contains('light');
                const gridColor = isDark ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.05)';
                const tickColor = isDark ? '#64748b' : '#94a3b8';
                const ac = v('--ac');
                // Sumbu ringkas mengikuti skala: rb / Jt / M. Tooltip menampilkan nominal penuh.
                const rupiah = (n) => {
                    const abs = Math.abs(n);
                    const [div, unit] = abs >= 1e9 ? [1e9, ' M'] : abs >= 1e6 ? [1e6, ' Jt'] : abs >= 1e3 ? [1e3, ' rb'] : [1, ''];
                    return 'Rp ' + (n / div).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + unit;
                };
                const fullRupiah = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');

                chart?.destroy();
                chart = new Chart(this.$refs.canvas, {
                    type: 'line',
                    data: {
                        labels: d.labels,
                        datasets: [{
                            label: 'Penjualan',
                            data: d.data,
                            borderColor: ac,
                            backgroundColor: `rgba(${v('--ac-rgb')},.12)`,
                            pointBackgroundColor: ac,
                            pointBorderColor: v('--surface'),
                            pointBorderWidth: 2,
                            pointRadius: 5,
                            pointHoverRadius: 7,
                            tension: 0.4,
                            cubicInterpolationMode: 'monotone',
                            fill: true,
                            borderWidth: 2.5,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: v('--surface2'),
                                borderColor: v('--border'),
                                borderWidth: 1,
                                titleColor: tickColor,
                                bodyColor: v('--text'),
                                padding: 12,
                                cornerRadius: 12,
                                displayColors: false,
                                callbacks: { label: (ctx) => fullRupiah(ctx.raw) },
                            },
                        },
                        scales: {
                            x: { grid: { color: gridColor }, ticks: { color: tickColor, font: { size: 11, family: 'Plus Jakarta Sans' } } },
                            y: {
                                grid: { color: gridColor },
                                ticks: { color: tickColor, font: { size: 11, family: 'Plus Jakarta Sans' }, callback: (n) => rupiah(n), maxTicksLimit: 6 },
                            },
                        },
                    },
                });
            },
        };
    });
});
