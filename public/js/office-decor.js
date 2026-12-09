// Trang trí văn phòng 3D theo mùa và sự kiện trong năm.
// Tự chọn chủ đề theo ngày hôm nay (có tính lịch âm cho Tết và Trung thu), hoặc người dùng chọn tay.

export const THEMES = {
    tet: { label: 'Tết Nguyên Đán', icon: '🧧' },
    trungthu: { label: 'Tết Trung Thu', icon: '🏮' },
    christmas: { label: 'Giáng sinh', icon: '🎄' },
    spring: { label: 'Mùa xuân', icon: '🌸' },
    summer: { label: 'Mùa hè', icon: '🌴' },
    autumn: { label: 'Mùa thu', icon: '🍂' },
    winter: { label: 'Mùa đông', icon: '⛄' },
    none: { label: 'Mặc định', icon: '🎨' },
};

// Ngày âm lịch (tháng, ngày) từ lịch Chinese của trình duyệt — trùng lịch Việt trong hầu hết các năm.
function lunar(d) {
    try {
        const parts = new Intl.DateTimeFormat('en-u-ca-chinese', { month: 'numeric', day: 'numeric' }).formatToParts(d);
        const m = parseInt(parts.find((p) => p.type === 'month').value, 10);
        const day = parseInt(parts.find((p) => p.type === 'day').value, 10);
        const leap = /bis/.test(parts.find((p) => p.type === 'month').value);
        return Number.isNaN(m) || Number.isNaN(day) ? null : { m, d: day, leap };
    } catch { return null; }
}

/** Chủ đề theo ngày: Tết > Giáng sinh > Trung thu > mùa trong năm. */
export function autoTheme(date = new Date()) {
    const l = lunar(date);
    if (l && !l.leap) {
        if ((l.m === 12 && l.d >= 16) || (l.m === 1 && l.d <= 15)) return 'tet';
    }
    const mo = date.getMonth() + 1, da = date.getDate();
    if (mo === 12 && da >= 8) return 'christmas';
    if (l && !l.leap && l.m === 8 && l.d <= 18) return 'trungthu';
    if (mo >= 2 && mo <= 4) return 'spring';
    if (mo >= 5 && mo <= 7) return 'summer';
    if (mo >= 8 && mo <= 10) return 'autumn';
    return 'winter';
}

// Bầu trời, sương mù và ánh sáng theo chủ đề
const LOOK = {
    none: { sky: ['#1e1b4b', '#5b21b6', '#db2777', '#fdba74'], fog: 0x3b1d6e, hemi: [0xfff7ed, 0x4c1d95], sun: 0xfff1e0 },
    tet: { sky: ['#450a0a', '#b91c1c', '#ea580c', '#fcd34d'], fog: 0x7f1d1d, hemi: [0xfff1e0, 0x7f1d1d], sun: 0xffe4b5 },
    trungthu: { sky: ['#0b1033', '#1e1b4b', '#4c1d95', '#f59e0b'], fog: 0x1e1b4b, hemi: [0xe0e7ff, 0x312e81], sun: 0xc7d2fe },
    christmas: { sky: ['#0c2a4a', '#14532d', '#9f1239', '#fecaca'], fog: 0x14532d, hemi: [0xf0fdf4, 0x7f1d1d], sun: 0xfff7ed },
    spring: { sky: ['#7dd3fc', '#bae6fd', '#fbcfe8', '#fef9c3'], fog: 0xbae6fd, hemi: [0xfff7fb, 0x86efac], sun: 0xfffbeb },
    summer: { sky: ['#0369a1', '#0ea5e9', '#7dd3fc', '#fde68a'], fog: 0x38bdf8, hemi: [0xfffbeb, 0x0ea5e9], sun: 0xfff3c4 },
    autumn: { sky: ['#7c2d12', '#c2410c', '#f59e0b', '#fde68a'], fog: 0x9a3412, hemi: [0xfff1e0, 0x92400e], sun: 0xffdca8 },
    winter: { sky: ['#1e3a8a', '#3b82f6', '#93c5fd', '#e0f2fe'], fog: 0x3b82f6, hemi: [0xeff6ff, 0x1e3a8a], sun: 0xe0f2ff },
};
export const lookOf = (key) => LOOK[key] ?? LOOK.none;

// Hạt rơi / bay theo chủ đề
const WEATHER = {
    tet: { n: 240, colors: [0xfacc15, 0xef4444, 0xfde047, 0xf97316], size: 0.16, fall: 0.55, drift: 0.7 },
    trungthu: { n: 130, colors: [0xfef08a, 0xbef264, 0xfde047], size: 0.17, fall: 0, drift: 0.6, float: true },
    christmas: { n: 460, colors: [0xffffff, 0xe0f2fe], size: 0.15, fall: 0.7, drift: 0.35 },
    spring: { n: 220, colors: [0xfbcfe8, 0xf9a8d4, 0xffffff, 0xfecdd3], size: 0.15, fall: 0.45, drift: 0.9 },
    summer: { n: 110, colors: [0xbae6fd, 0xffffff, 0xfef08a], size: 0.13, fall: -0.3, drift: 0.4 },
    autumn: { n: 230, colors: [0xea580c, 0xdc2626, 0xf59e0b, 0xb45309], size: 0.18, fall: 0.7, drift: 1.0 },
    winter: { n: 520, colors: [0xffffff, 0xdbeafe, 0xbfdbfe], size: 0.15, fall: 0.6, drift: 0.3 },
};

export function createWeather(THREE, scene, W) {
    let pts = null, cfg = null, base = null, D = 30;
    const dispose = () => { if (pts) { scene.remove(pts); pts.geometry.dispose(); pts.material.dispose(); pts = null; } };
    return {
        set(key, depth) {
            dispose();
            cfg = WEATHER[key];
            D = depth;
            if (!cfg) return;
            const pos = new Float32Array(cfg.n * 3), col = new Float32Array(cfg.n * 3);
            base = [];
            for (let i = 0; i < cfg.n; i++) {
                const x = (Math.random() - 0.5) * (W - 2), y = Math.random() * 8, z = (Math.random() - 0.5) * D;
                pos.set([x, y, z], i * 3);
                base.push({ x, y, z, ph: Math.random() * 6.28 });
                const c = new THREE.Color(cfg.colors[i % cfg.colors.length]);
                col.set([c.r, c.g, c.b], i * 3);
            }
            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
            geo.setAttribute('color', new THREE.BufferAttribute(col, 3));
            pts = new THREE.Points(geo, new THREE.PointsMaterial({ size: cfg.size, vertexColors: true, transparent: true, opacity: 0.9, toneMapped: false, depthWrite: false }));
            pts.frustumCulled = false;
            scene.add(pts);
        },
        update(dt, t, still) {
            if (!pts || still) return;
            const a = pts.geometry.attributes.position.array;
            for (let i = 0; i < cfg.n; i++) {
                const b = base[i];
                if (cfg.float) { // đom đóm lơ lửng
                    a[i * 3] = b.x + Math.sin(t * 0.4 + b.ph) * 1.5;
                    a[i * 3 + 1] = 0.6 + ((b.y * 0.6 + Math.sin(t * 0.6 + b.ph) * 0.8) % 5);
                    a[i * 3 + 2] = b.z + Math.cos(t * 0.35 + b.ph) * 1.5;
                    continue;
                }
                let y = a[i * 3 + 1] - cfg.fall * dt;
                if (y < 0) y = 8; else if (y > 8) y = 0;
                a[i * 3 + 1] = y;
                a[i * 3] = b.x + Math.sin(t * 0.7 + b.ph + y) * cfg.drift;
            }
            pts.geometry.attributes.position.needsUpdate = true;
        },
    };
}

// ---------- Dựng đồ trang trí ----------
export function buildDecor(c, key, D) {
    const { THREE, mat, glow, mesh, box, cyl, neonSign, canvasTexture, W, REC } = c;
    const g = new THREE.Group();
    const bulbs = [];     // vật liệu đèn nhấp nháy
    const pulses = [];    // đối tượng đập nhịp (pháo hoa)
    let seed = 7;
    const rnd = () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647; };
    const zb = -D / 2, rz0 = D / 2 - REC, zc = rz0 + REC / 2 + 0.3;
    const add = (o) => { g.add(o); return o; };
    const GOLD = 0xfacc15;
    const sph = (r, ws = 14, hs = 10) => new THREE.SphereGeometry(r, ws, hs);
    const goldMat = () => mat(GOLD, { metalness: 0.8, roughness: 0.3 });

    // --- Đèn lồng treo từ trần ---
    function cord(x, y, z) { add(cyl(0.008, 0.008, 6.7 - y, mat(0x111827), x, (6.7 + y) / 2, z, 4)); }
    function lantern(x, y, z, color, s = 1, kind = 'round') {
        s *= 1.4;
        const L = new THREE.Group();
        if (kind === 'star') {
            const sh = new THREE.Shape(), R = 0.5 * s, r = 0.22 * s;
            for (let i = 0; i < 10; i++) { const a = (i / 10) * Math.PI * 2 + Math.PI / 2, rad = i % 2 ? r : R; sh[i ? 'lineTo' : 'moveTo'](Math.cos(a) * rad, Math.sin(a) * rad); }
            sh.closePath();
            const st = new THREE.Mesh(new THREE.ExtrudeGeometry(sh, { depth: 0.14 * s, bevelEnabled: false }), glow(color, 1.7));
            st.position.z = -0.07 * s;
            L.add(st);
            L.add(mesh(sph(0.1 * s), glow(0xfef08a, 2.5), 0, 0, 0, false));
            L.add(cyl(0.015, 0.008, 0.5 * s, mat(color), 0, -0.55 * s, 0, 5));
        } else {
            const body = kind === 'tube' ? new THREE.CylinderGeometry(0.26 * s, 0.26 * s, 0.6 * s, 18) : sph(0.32 * s, 18, 14);
            const b = mesh(body, glow(color, 1.5), 0, 0, 0, false);
            if (kind === 'round') b.scale.y = 0.85;
            L.add(b);
            for (const sy of [-1, 1]) L.add(cyl(0.12 * s, 0.1 * s, 0.05 * s, goldMat(), 0, sy * (kind === 'tube' ? 0.32 : 0.27) * s, 0, 10));
            L.add(cyl(0.012, 0.012, 0.4 * s, mat(GOLD), 0, -0.55 * s, 0, 4));
            L.add(mesh(sph(0.04 * s), mat(GOLD), 0, -0.76 * s, 0, false));
        }
        L.position.set(x, y, z);
        L.rotation.y = rnd() * 3;
        add(L);
        cord(x, y + 0.4, z);
        return L;
    }
    // --- Dây đèn nhấp nháy (võng) ---
    function stringLights(x1, z1, x2, z2, y, colors, n = 30, sag = 0.5) {
        for (let i = 0; i <= n; i++) {
            const t = i / n;
            const m = glow(colors[i % colors.length], 2);
            bulbs.push({ m, ph: i * 0.7 });
            add(mesh(sph(0.07, 8, 6), m, x1 + (x2 - x1) * t, y - Math.sin(Math.PI * t) * sag, z1 + (z2 - z1) * t, false));
        }
    }
    // --- Cờ tam giác ---
    function bunting(x1, z1, x2, z2, y, colors, n = 14, sag = 0.6) {
        for (let i = 0; i <= n; i++) {
            const t = i / n;
            const f = new THREE.Mesh(new THREE.ConeGeometry(0.22, 0.45, 3), mat(colors[i % colors.length], { side: THREE.DoubleSide }));
            f.rotation.x = Math.PI;
            f.position.set(x1 + (x2 - x1) * t, y - Math.sin(Math.PI * t) * sag - 0.25, z1 + (z2 - z1) * t);
            add(f);
        }
    }
    // --- Chậu & cây ---
    const pot = (x, z, color, r = 0.4, h = 0.6) => add(cyl(r, r * 0.8, h, mat(color), x, h / 2, z, 16));
    function crownTree(x, z, trunkH, crown, colors, count, spread, s = 1) {
        pot(x, z, 0xb45309, 0.5 * s, 0.5 * s);
        add(cyl(0.1 * s, 0.17 * s, trunkH * s, mat(0x5b3a1e), x, trunkH * s / 2 + 0.4 * s, z, 8));
        for (const sd of [-1, 1]) { // cành
            const br = cyl(0.04 * s, 0.07 * s, 1.1 * s, mat(0x5b3a1e), x + sd * 0.35 * s, trunkH * s * 0.8 + 0.4, z, 6);
            br.rotation.z = -sd * 0.7;
            add(br);
        }
        const cy = (trunkH + 0.4) * s + crown * 0.5 * s;
        for (let i = 0; i < count; i++) {
            const a = rnd() * 6.28, b = rnd() * 3.14, rr = rnd() * spread * s;
            add(mesh(new THREE.IcosahedronGeometry((0.12 + rnd() * 0.12) * s, 0), mat(colors[i % colors.length], { flatShading: true, roughness: 0.8 }),
                x + Math.cos(a) * Math.sin(b) * rr, cy + Math.cos(b) * rr * 0.8, z + Math.sin(a) * Math.sin(b) * rr, false));
        }
    }
    const blossom = (x, z, colors, s = 1) => crownTree(x, z, 1.5, 1.6, colors, 46, 1.25, s);
    function pine(x, z, s = 1, snow = false, tiers = 4) {
        add(cyl(0.14 * s, 0.2 * s, 0.7 * s, mat(0x5b3a1e), x, 0.35 * s, z, 8));
        for (let i = 0; i < tiers; i++) {
            const r = (1.15 - i * 0.24) * s, h = 1.0 * s, y = (0.8 + i * 0.62) * s;
            add(mesh(new THREE.ConeGeometry(r, h, 10), mat(0x15803d, { flatShading: true }), x, y + h / 2, z));
            if (snow) add(mesh(new THREE.ConeGeometry(r * 0.82, h * 0.55, 10), mat(0xffffff, { roughness: 0.95 }), x, y + h * 0.72, z, false));
        }
        return (0.8 + tiers * 0.62) * s + 0.4 * s;
    }
    function xmasTree(x, z, s = 1.3) {
        const top = pine(x, z, s, false, 5);
        const bc = [0xef4444, 0xfacc15, 0x3b82f6, 0xf8fafc, 0xec4899];
        for (let i = 0; i < 34; i++) {
            const t = i / 34, ang = t * 6.28 * 4, yy = (0.9 + t * 2.7) * s, rr = (1.05 - t * 0.9) * s * 0.92;
            if (i % 2) { const m = glow(bc[i % 5], 2); bulbs.push({ m, ph: i }); add(mesh(sph(0.06 * s, 8, 6), m, x + Math.cos(ang) * rr, yy, z + Math.sin(ang) * rr, false)); }
            else add(mesh(sph(0.09 * s, 10, 8), mat(bc[i % 5], { metalness: 0.5, roughness: 0.2 }), x + Math.cos(ang) * rr, yy, z + Math.sin(ang) * rr, false));
        }
        const star = add(mesh(new THREE.OctahedronGeometry(0.2 * s, 0), glow(GOLD, 3), x, top + 0.15 * s, z, false));
        star.scale.y = 1.4;
        for (let i = 0; i < 5; i++) { // quà dưới gốc
            const a = i * 1.3 + 0.4;
            const pr = add(box(0.4 * s, 0.32 * s, 0.4 * s, mat(bc[i]), x + Math.cos(a) * 1.3 * s, 0.16 * s, z + Math.sin(a) * 1.3 * s));
            add(box(0.42 * s, 0.34 * s, 0.07 * s, mat(0xf8fafc), pr.position.x, 0.16 * s, pr.position.z));
        }
    }
    function snowman(x, z, s = 1) {
        const w = mat(0xffffff, { roughness: 0.95 });
        add(mesh(sph(0.55 * s, 20, 14), w, x, 0.5 * s, z));
        add(mesh(sph(0.4 * s, 20, 14), w, x, 1.3 * s, z));
        add(mesh(sph(0.28 * s, 20, 14), w, x, 1.88 * s, z));
        for (const sx of [-1, 1]) add(mesh(sph(0.035 * s, 8, 6), mat(0x111827), x + sx * 0.09 * s, 1.95 * s, z + 0.25 * s, false));
        const carrot = add(mesh(new THREE.ConeGeometry(0.05 * s, 0.3 * s, 8), mat(0xf97316), x, 1.88 * s, z + 0.36 * s));
        carrot.rotation.x = Math.PI / 2;
        add(mesh(new THREE.TorusGeometry(0.27 * s, 0.07 * s, 8, 20), mat(0xdc2626), x, 1.62 * s, z)).rotation.x = Math.PI / 2;
        add(cyl(0.3 * s, 0.3 * s, 0.04 * s, mat(0x111827), x, 2.1 * s, z, 16));
        add(cyl(0.18 * s, 0.18 * s, 0.28 * s, mat(0x111827), x, 2.26 * s, z, 16));
        for (const sy of [1.3, 1.05, 0.8]) add(mesh(sph(0.04 * s, 8, 6), mat(0x111827), x, sy * s, z + 0.5 * s * (sy === 1.3 ? 0.79 : 1.0), false));
    }
    function palm(x, z, s = 1) {
        for (let i = 0; i < 4; i++) {
            const seg = cyl(0.13 * s, 0.17 * s, 1.0 * s, mat(0x92400e), x + i * 0.12 * s, (0.5 + i * 0.95) * s, z, 8);
            seg.rotation.z = -0.12;
            add(seg);
        }
        const tx = x + 0.5 * s, ty = 4.0 * s;
        for (let i = 0; i < 8; i++) {
            const a = (i / 8) * 6.28;
            const leaf = add(mesh(new THREE.ConeGeometry(0.2 * s, 2.1 * s, 4), mat(i % 2 ? 0x16a34a : 0x22c55e, { flatShading: true }), tx + Math.cos(a) * 0.9 * s, ty - 0.2 * s, z + Math.sin(a) * 0.9 * s));
            leaf.rotation.set(Math.sin(a) * 1.25, 0, -Math.cos(a) * 1.25);
        }
        for (const [dx, dz] of [[0.12, 0.1], [-0.1, 0.12], [0.02, -0.14]]) add(mesh(sph(0.15 * s), mat(0x78350f), tx + dx, ty - 0.35 * s, z + dz, false));
    }
    function umbrella(x, z, color = 0xef4444) {
        add(cyl(0.04, 0.04, 2.6, mat(0xf1f5f9), x, 1.3, z, 8));
        const top = add(mesh(new THREE.ConeGeometry(1.6, 0.6, 8), mat(color, { flatShading: true, side: THREE.DoubleSide }), x, 2.7, z));
        add(mesh(sph(0.07), mat(0xf8fafc), x, 3.05, z, false));
        add(cyl(0.6, 0.6, 0.06, mat(0xfef3c7), x + 1.4, 0.05, z + 0.5, 20)); // khăn bãi biển
        return top;
    }
    function beachBall(x, z) {
        add(mesh(sph(0.35, 18, 14), mat(0xf8fafc, { roughness: 0.4 }), x, 0.35, z));
        [[0xef4444, 0], [0x3b82f6, 1.05], [0xfacc15, 2.1]].forEach(([cl, a]) => { const r = add(mesh(new THREE.TorusGeometry(0.352, 0.04, 6, 24), mat(cl), x, 0.35, z)); r.rotation.y = a; });
    }
    function maple(x, z, s = 1) { crownTree(x, z, 1.6, 1.8, [0xea580c, 0xdc2626, 0xf59e0b, 0xb45309, 0xfbbf24], 60, 1.35, s); }
    function pumpkin(x, z, s = 1) {
        const p = add(mesh(sph(0.42 * s, 16, 12), mat(0xf97316, { roughness: 0.7 }), x, 0.32 * s, z));
        p.scale.set(1.15, 0.8, 1.15);
        add(cyl(0.05 * s, 0.07 * s, 0.18 * s, mat(0x3f6212), x, 0.7 * s, z, 6));
    }
    function kumquat(x, z, s = 1) {
        pot(x, z, 0xdc2626, 0.42 * s, 0.55 * s);
        add(mesh(sph(0.62 * s, 14, 10), mat(0x15803d, { flatShading: true }), x, 1.1 * s, z));
        for (let i = 0; i < 20; i++) { const a = rnd() * 6.28, b = rnd() * 3.1; add(mesh(sph(0.075 * s, 8, 6), mat(0xf97316), x + Math.cos(a) * Math.sin(b) * 0.62 * s, 1.1 * s + Math.cos(b) * 0.55 * s, z + Math.sin(a) * Math.sin(b) * 0.62 * s, false)); }
        for (let i = 0; i < 4; i++) add(mesh(new THREE.BoxGeometry(0.16 * s, 0.24 * s, 0.01), mat(0xdc2626), x + (i - 1.5) * 0.28 * s, 0.95 * s, z + 0.6 * s, false)); // lì xì
    }
    function flowerPot(x, z, colors) {
        pot(x, z, 0xf8fafc, 0.32, 0.4);
        for (let i = 0; i < 6; i++) {
            const a = i * 1.05;
            add(cyl(0.012, 0.012, 0.5, mat(0x16a34a), x + Math.cos(a) * 0.12, 0.65, z + Math.sin(a) * 0.12, 4));
            add(mesh(sph(0.08, 8, 6), mat(colors[i % colors.length]), x + Math.cos(a) * 0.12, 0.92, z + Math.sin(a) * 0.12, false));
        }
    }
    function snowflake(x, y, z, s = 1) {
        const f = new THREE.Group();
        for (let i = 0; i < 3; i++) { const b = new THREE.Mesh(new THREE.BoxGeometry(0.9 * s, 0.05 * s, 0.03 * s), glow(0xdbeafe, 1.6)); b.rotation.z = (i * Math.PI) / 3; f.add(b); }
        f.position.set(x, y, z);
        add(f);
        cord(x, y + 0.45 * s, z);
    }
    function banner(x, lines, bg, fg, border) {
        const h = lines.length * 0.82 + 0.5;
        const { tex } = canvasTexture(128, Math.round(h * 128), (cx, w, hh) => {
            cx.fillStyle = bg; cx.fillRect(0, 0, w, hh);
            cx.strokeStyle = border; cx.lineWidth = 6; cx.strokeRect(5, 5, w - 10, hh - 10);
            cx.fillStyle = fg; cx.textAlign = 'center'; cx.textBaseline = 'middle'; cx.font = 'bold 26px "Segoe UI", system-ui, sans-serif';
            lines.forEach((ln, i) => cx.fillText(ln, w / 2, 36 + i * 105, w - 14));
        });
        const b = new THREE.Mesh(new THREE.PlaneGeometry(1.0, h), new THREE.MeshBasicMaterial({ map: tex, toneMapped: false }));
        b.position.set(x, 5.4 - h / 2, zb + 0.3);
        add(b);
    }
    function sideSigns(left, right, color, font = 'bold 110px "Segoe UI", system-ui, sans-serif') {
        for (const [x, t] of [[-8.4, left], [8.4, right]]) {
            const s = neonSign(t, color, 4.6, 1.15, font);
            s.position.set(x, 4.5, zb + 0.3);
            add(s);
        }
    }
    const stars = (n, col = 0xffffff) => {
        const pos = new Float32Array(n * 3);
        for (let i = 0; i < n; i++) pos.set([(rnd() - 0.5) * 120, 7 + rnd() * 22, zb - 8 - rnd() * 20], i * 3);
        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
        add(new THREE.Points(geo, new THREE.PointsMaterial({ size: 0.35, color: col, toneMapped: false, fog: false })));
    };
    const rowsZ = [zb + 10, zb + 17, zb + 24].filter((z) => z < rz0 - 3);
    const colsX = [-21, -13, -4.5, 4.5, 13, 21];
    // vị trí đặt cây ở các góc trống
    const corners = [[-23.5, zb + 3.2], [23.5, zb + 3.2], [-4.6, zb + 12], [4.6, zb + 12]];
    const recCorners = [[-W / 2 + 2.6, D / 2 - 2.4], [16.4, D / 2 - 1.8], [-1.5, D / 2 - 1.8]];

    switch (key) {
        case 'tet': {
            banner(-6.6, ['AN', 'KHANG', 'THỊNH', 'VƯỢNG'], '#b91c1c', '#fde047', '#fde047');
            banner(6.6, ['VẠN', 'SỰ', 'NHƯ', 'Ý'], '#b91c1c', '#fde047', '#fde047');
            sideSigns('CHÚC MỪNG', 'NĂM MỚI', '#fb7185', 'bold 100px "Segoe UI", system-ui, sans-serif');
            rowsZ.forEach((z, r) => colsX.forEach((x, i) => lantern(x + (r % 2 ? 4 : 0) * 0.4, 5.1 + rnd() * 0.5, z + (i % 2) * 2, i % 3 === 0 ? 0xfacc15 : 0xef4444, 1.05, i % 2 ? 'tube' : 'round')));
            corners.slice(0, 2).forEach(([x, z], i) => blossom(x, z, i ? [0xf9a8d4, 0xfb7185, 0xfbcfe8, 0xf472b6] : [0xfacc15, 0xfde047, 0xfbbf24, 0xfef08a]));
            corners.slice(2).forEach(([x, z]) => kumquat(x, z, 1.1));
            recCorners.forEach(([x, z], i) => (i % 2 ? kumquat(x, z, 1.0) : blossom(x, z, [0xfacc15, 0xfde047, 0xfbbf24], 0.9)));
            // pháo hoa trên bầu trời
            [[-18, 16, 0xfacc15], [10, 19, 0xef4444], [26, 14, 0xfb923c]].forEach(([x, y, col]) => {
                const pos = new Float32Array(80 * 3);
                for (let i = 0; i < 80; i++) { const a = rnd() * 6.28, b = Math.acos(2 * rnd() - 1), r = 2.2 + rnd() * 0.5; pos.set([Math.sin(b) * Math.cos(a) * r, Math.sin(b) * Math.sin(a) * r, Math.cos(b) * r], i * 3); }
                const geo = new THREE.BufferGeometry();
                geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
                const fw = new THREE.Points(geo, new THREE.PointsMaterial({ size: 0.4, color: col, toneMapped: false, fog: false }));
                fw.position.set(x, y, zb - 10);
                add(fw);
                pulses.push(fw);
            });
            break;
        }
        case 'trungthu': {
            sideSigns('TRUNG THU', 'RƯỚC ĐÈN', '#fbbf24');
            stars(160, 0xfef9c3);
            const moon = add(mesh(sph(3.4, 28, 20), new THREE.MeshStandardMaterial({ color: 0xfef9c3, emissive: 0xfde68a, emissiveIntensity: 1.4, fog: false }), -14, 12, zb - 12, false));
            add(mesh(sph(4.4, 20, 14), new THREE.MeshBasicMaterial({ color: 0xfde68a, transparent: true, opacity: 0.18, fog: false, depthWrite: false }), -14, 12, zb - 12, false));
            for (const [mx, my, mr] of [[-1, 0.6, 0.7], [0.9, -0.9, 0.5], [0.3, 1.3, 0.4]]) add(mesh(sph(mr, 12, 8), new THREE.MeshBasicMaterial({ color: 0xfcd34d, transparent: true, opacity: 0.45, fog: false }), -14 + mx, 12 + my, zb - 8.6, false));
            const cols = [0xef4444, 0xfacc15, 0xf97316, 0xec4899, 0x22c55e, 0x3b82f6];
            rowsZ.forEach((z, r) => colsX.forEach((x, i) => lantern(x + r * 0.8, 5.0 + rnd() * 0.6, z + (i % 2) * 2, cols[(i + r) % cols.length], 1.05, (i + r) % 3 === 0 ? 'star' : 'round')));
            stringLights(-25, zb + 0.5, -9, zb + 0.5, 5.7, [0xfde047, 0xfb923c], 20, 0.4);
            stringLights(9, zb + 0.5, 25, zb + 0.5, 5.7, [0xfde047, 0xfb923c], 20, 0.4);
            // bàn bánh Trung thu + trà
            const tb = (x, z) => {
                add(cyl(1.2, 1.2, 0.07, mat(0x7c2d12), x, 0.8, z, 24));
                add(cyl(0.1, 0.1, 0.8, mat(0x5b3a1e), x, 0.4, z, 8));
                add(cyl(0.7, 0.7, 0.04, mat(0xfef3c7), x, 0.86, z, 24));
                for (let i = 0; i < 6; i++) { const a = i * 1.05; add(cyl(0.16, 0.16, 0.1, mat(i % 2 ? 0xb45309 : 0xd97706), x + Math.cos(a) * 0.42, 0.93, z + Math.sin(a) * 0.42, 14)); }
                add(cyl(0.12, 0.1, 0.16, mat(0xf8fafc), x, 0.96, z, 12));
                add(mesh(new THREE.ConeGeometry(0.2, 0.28, 5), glow(0xfacc15, 1.8), x, 1.2, z, false));
            };
            tb(-4.6, zb + 12); tb(4.6, zb + 12);
            // đèn ông sao lớn ở khu giải trí
            lantern(-12, 4.2, zc - 5.5, 0xef4444, 2.0, 'star'); lantern(12, 4.2, zc - 5.5, 0xfacc15, 2.0, 'star');
            corners.slice(0, 2).forEach(([x, z]) => { lantern(x, 3.2, z, 0xf97316, 1.6, 'round'); pot(x, z, 0x7c2d12, 0.5, 0.5); });
            break;
        }
        case 'christmas': {
            sideSigns('MERRY', 'CHRISTMAS', '#f87171');
            stars(120, 0xffffff);
            corners.slice(0, 2).forEach(([x, z]) => xmasTree(x, z, 1.25));
            xmasTree(0, zb + 14.5, 1.6);
            [[-W / 2 + 2.8, D / 2 - 2.6], [16.8, D / 2 - 2]].forEach(([x, z]) => pine(x, z, 1.1, true, 4));
            snowman(-1.5, D / 2 - 2, 1.0);
            stringLights(-25, zb + 0.5, -9, zb + 0.5, 5.6, [0xef4444, 0x22c55e, 0xfacc15, 0x3b82f6], 24, 0.5);
            stringLights(9, zb + 0.5, 25, zb + 0.5, 5.6, [0xef4444, 0x22c55e, 0xfacc15, 0x3b82f6], 24, 0.5);
            stringLights(-25, rz0 + 0.5, 25, rz0 + 0.5, 5.4, [0xef4444, 0x22c55e, 0xfacc15, 0xf8fafc], 52, 0.7);
            rowsZ.forEach((z, r) => colsX.forEach((x, i) => { // quả cầu treo
                const y = 5.2 + rnd() * 0.5;
                add(mesh(sph(0.25, 14, 10), mat([0xef4444, 0xfacc15, 0xf8fafc, 0x16a34a][(i + r) % 4], { metalness: 0.6, roughness: 0.2 }), x + r, y, z + (i % 2) * 2, false));
                cord(x + r, y + 0.25, z + (i % 2) * 2);
            }));
            // vòng nguyệt quế trên tường
            for (const x of [-22, 22]) { const w = add(mesh(new THREE.TorusGeometry(0.7, 0.14, 8, 24), mat(0x166534), x, 3.4, zb + 0.3)); add(mesh(sph(0.1, 8, 6), mat(0xdc2626), x + 0.45, 2.95, zb + 0.45, false)); }
            break;
        }
        case 'spring': {
            sideSigns('XUÂN VỀ', 'HOA NỞ', '#f472b6');
            const pinks = [0xfbcfe8, 0xf9a8d4, 0xfecdd3, 0xffffff];
            corners.slice(0, 2).forEach(([x, z]) => blossom(x, z, pinks, 1.1));
            corners.slice(2).forEach(([x, z]) => blossom(x, z, [0xfef08a, 0xfde047, 0xfbcfe8], 0.8));
            recCorners.forEach(([x, z]) => blossom(x, z, pinks, 0.9));
            [[-9, zb + 14], [9, zb + 14], [-24, zb + 24], [24, zb + 24], [-24, rz0 - 3], [24, rz0 - 3]].forEach(([x, z], i) => flowerPot(x, z, i % 2 ? [0xf472b6, 0xfacc15, 0xffffff] : [0xa78bfa, 0xfb7185, 0xfde047]));
            bunting(-25, zb + 0.6, -9, zb + 0.6, 5.7, [0xfbcfe8, 0xbbf7d0, 0xfef08a, 0xddd6fe], 12, 0.5);
            bunting(9, zb + 0.6, 25, zb + 0.6, 5.7, [0xfbcfe8, 0xbbf7d0, 0xfef08a, 0xddd6fe], 12, 0.5);
            rowsZ.forEach((z, r) => colsX.forEach((x, i) => { // giỏ hoa treo
                const y = 5.0 + rnd() * 0.5;
                add(mesh(sph(0.3, 12, 8), mat([0xf9a8d4, 0xfde047, 0xc4b5fd, 0xfda4af][(i + r) % 4], { flatShading: true }), x + r, y, z + (i % 2) * 2, false));
                cord(x + r, y + 0.3, z + (i % 2) * 2);
            }));
            break;
        }
        case 'summer': {
            sideSigns('HÈ SÔI ĐỘNG', 'SUMMER', '#fbbf24', 'bold 92px "Segoe UI", system-ui, sans-serif');
            add(mesh(sph(3.2, 28, 20), new THREE.MeshStandardMaterial({ color: 0xfef08a, emissive: 0xfacc15, emissiveIntensity: 1.6, fog: false }), 16, 12, zb - 12, false));
            corners.slice(0, 2).forEach(([x, z]) => palm(x, z, 1.1));
            palm(-W / 2 + 2.4, D / 2 - 2.6, 1.0); palm(W / 2 - 2.4, rz0 + 1.5, 1.0);
            umbrella(-1.5, D / 2 - 2.8, 0xef4444); umbrella(16.8, D / 2 - 2.6, 0x3b82f6);
            beachBall(2.4, D / 2 - 2.3); beachBall(14.5, D / 2 - 3);
            add(mesh(new THREE.TorusGeometry(0.5, 0.17, 10, 24), mat(0xfacc15), 5, 0.17, D / 2 - 2.4)).rotation.x = Math.PI / 2; // phao
            bunting(-25, zb + 0.6, 25, zb + 0.6, 5.8, [0xef4444, 0xfacc15, 0x0ea5e9, 0x22c55e, 0xf97316], 36, 0.9);
            bunting(-25, rz0 + 0.6, 25, rz0 + 0.6, 5.5, [0x0ea5e9, 0xfacc15, 0xf472b6, 0x22c55e], 36, 0.9);
            rowsZ.forEach((z, r) => colsX.forEach((x, i) => { // đèn lồng giấy tông mát
                lantern(x + r, 5.1 + rnd() * 0.5, z + (i % 2) * 2, [0x38bdf8, 0xfacc15, 0xfb7185, 0x4ade80][(i + r) % 4], 0.95, 'round');
            }));
            break;
        }
        case 'autumn': {
            sideSigns('THU SANG', 'LÁ VÀNG', '#fb923c');
            corners.slice(0, 2).forEach(([x, z]) => maple(x, z, 1.1));
            corners.slice(2).forEach(([x, z]) => maple(x, z, 0.8));
            recCorners.forEach(([x, z]) => maple(x, z, 0.9));
            [[-9.5, zb + 14], [9.5, zb + 14], [-24, zb + 26], [24, zb + 26], [-12, D / 2 - 2], [8, D / 2 - 2], [20, rz0 + 1.2]].forEach(([x, z], i) => { pumpkin(x, z, 1 + (i % 3) * 0.2); pumpkin(x + 0.8, z + 0.2, 0.7); });
            bunting(-25, zb + 0.6, -9, zb + 0.6, 5.7, [0xea580c, 0xdc2626, 0xf59e0b, 0xb45309], 14, 0.5);
            bunting(9, zb + 0.6, 25, zb + 0.6, 5.7, [0xea580c, 0xdc2626, 0xf59e0b, 0xb45309], 14, 0.5);
            stringLights(-25, rz0 + 0.5, 25, rz0 + 0.5, 5.4, [0xfbbf24, 0xf97316], 52, 0.7);
            rowsZ.forEach((z, r) => colsX.forEach((x, i) => lantern(x + r, 5.1 + rnd() * 0.5, z + (i % 2) * 2, [0xf97316, 0xdc2626, 0xf59e0b][(i + r) % 3], 0.9, 'tube')));
            break;
        }
        case 'winter': {
            sideSigns('ĐÔNG ẤM', 'WINTER', '#93c5fd');
            stars(80, 0xe0f2fe);
            corners.slice(0, 2).forEach(([x, z]) => pine(x, z, 1.25, true, 5));
            corners.slice(2).forEach(([x, z]) => pine(x, z, 0.9, true, 4));
            recCorners.forEach(([x, z], i) => (i === 1 ? snowman(x, z, 1.0) : pine(x, z, 1.0, true, 4)));
            snowman(-20, rz0 + 1.6, 0.9);
            stringLights(-25, zb + 0.5, -9, zb + 0.5, 5.6, [0xbfdbfe, 0xe0f2fe, 0xffffff], 24, 0.5);
            stringLights(9, zb + 0.5, 25, zb + 0.5, 5.6, [0xbfdbfe, 0xe0f2fe, 0xffffff], 24, 0.5);
            stringLights(-25, rz0 + 0.5, 25, rz0 + 0.5, 5.4, [0xbfdbfe, 0xffffff, 0xfef9c3], 52, 0.7);
            rowsZ.forEach((z, r) => colsX.forEach((x, i) => snowflake(x + r, 5.1 + rnd() * 0.5, z + (i % 2) * 2, 0.9 + rnd() * 0.5)));
            break;
        }
        default: break;
    }

    return {
        group: g,
        update(t) {
            for (const b of bulbs) b.m.emissiveIntensity = 1.2 + (Math.sin(t * 3 + b.ph) + 1) * 0.9;
            pulses.forEach((p, i) => { const k = 0.85 + Math.max(0, Math.sin(t * 1.2 + i * 2)) * 0.4; p.scale.setScalar(k); p.material.opacity = 1; });
        },
    };
}
