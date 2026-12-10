// Giao diện văn phòng 3D theo ngày lễ / sự kiện Việt Nam và theo mùa.
// Server (App\Support\OfficeTheme) chọn theme theo ngày (kể cả ngày âm lịch); file này lo phần hình ảnh:
// bầu trời, ánh sáng, hạt rơi, đồ trang trí, pháo hoa, biển neon.
import * as THREE from 'three';

// ---------- Bảng màu & cấu hình từng giao diện ----------
// sky: dải màu trời (trên → dưới) · fog · hemi: [trời, đất] · accents: 3 đèn khu
// particles: kind (spark|petal|snow|leaf|heart|confetti|ember), dir (up|down)
const LOOKS = {
    tet: { sky: ['#450a0a', '#991b1b', '#ea580c', '#fcd34d'], fog: 0x7f1d1d, hemi: [0xfff7ed, 0x7f1d1d], accents: [0xef4444, 0xfacc15, 0xf97316],
        particles: { kind: 'petal', colors: [0xfde047, 0xfacc15, 0xf9a8d4, 0xfb7185], dir: 'down', count: 220 }, logo: '#facc15', tag: '#fde68a', fireworks: [0xfacc15, 0xef4444, 0xfde68a, 0xf97316] },
    new_year: { sky: ['#020617', '#1e1b4b', '#4c1d95', '#a78bfa'], fog: 0x1e1b4b, hemi: [0xe0e7ff, 0x1e1b4b], accents: [0xfacc15, 0xe2e8f0, 0xa855f7],
        particles: { kind: 'confetti', colors: [0xfacc15, 0xfde68a, 0xe2e8f0, 0xc084fc], dir: 'down', count: 240 }, logo: '#fde047', tag: '#e2e8f0', fireworks: [0xfacc15, 0xe2e8f0, 0xc084fc, 0x22d3ee, 0xf472b6] },
    year_end_party: { sky: ['#0a0a0a', '#1c1917', '#422006', '#ca8a04'], fog: 0x1c1917, hemi: [0xfef3c7, 0x1c1917], accents: [0xeab308, 0xf8fafc, 0x7c3aed],
        particles: { kind: 'confetti', colors: [0xeab308, 0xfde68a, 0xf8fafc, 0xa78bfa, 0xd4d4d8], dir: 'down', count: 260 }, logo: '#fbbf24', tag: '#fef3c7', fireworks: [0xeab308, 0xfde68a, 0xf8fafc, 0xa78bfa] },
    christmas: { sky: ['#020617', '#0f172a', '#1e3a8a', '#60a5fa'], fog: 0x1e3a8a, hemi: [0xe0f2fe, 0x14532d], accents: [0xef4444, 0x22c55e, 0xfacc15],
        particles: { kind: 'snow', colors: [0xffffff, 0xe0f2fe, 0xf8fafc], dir: 'down', count: 320 }, logo: '#ef4444', tag: '#bbf7d0' },
    mid_autumn: { sky: ['#0c0a2e', '#1e1b4b', '#7c2d12', '#f59e0b'], fog: 0x3b1d0e, hemi: [0xffedd5, 0x312e81], accents: [0xf97316, 0xfacc15, 0xef4444],
        particles: { kind: 'spark', colors: [0xfde68a, 0xfacc15, 0xfdba74], dir: 'up', count: 140 }, logo: '#fb923c', tag: '#fde68a', moon: true },
    hung_kings: { sky: ['#1e3a8a', '#2563eb', '#60a5fa', '#fde68a'], fog: 0x1e40af, hemi: [0xfff7ed, 0x1e3a8a], accents: [0xef4444, 0xfacc15, 0x22c55e],
        particles: { kind: 'petal', colors: [0xfacc15, 0xfde68a, 0xf9a8d4], dir: 'down', count: 120 }, logo: '#ef4444', tag: '#fde047', flags: true },
    reunification: { sky: ['#1e3a8a', '#2563eb', '#93c5fd', '#fef3c7'], fog: 0x1e40af, hemi: [0xfff7ed, 0x7f1d1d], accents: [0xef4444, 0xfacc15, 0xef4444],
        particles: { kind: 'confetti', colors: [0xef4444, 0xfacc15, 0xdc2626], dir: 'down', count: 200 }, logo: '#ef4444', tag: '#fde047', flags: true, fireworks: [0xef4444, 0xfacc15] },
    national_day: { sky: ['#1e3a8a', '#2563eb', '#93c5fd', '#fef3c7'], fog: 0x1e40af, hemi: [0xfff7ed, 0x7f1d1d], accents: [0xef4444, 0xfacc15, 0xef4444],
        particles: { kind: 'confetti', colors: [0xef4444, 0xfacc15, 0xdc2626], dir: 'down', count: 200 }, logo: '#ef4444', tag: '#fde047', flags: true, fireworks: [0xef4444, 0xfacc15] },
    valentine: { sky: ['#4a044e', '#9d174d', '#ec4899', '#fbcfe8'], fog: 0x831843, hemi: [0xfff1f2, 0x831843], accents: [0xec4899, 0xf43f5e, 0xf9a8d4],
        particles: { kind: 'heart', colors: [0xf43f5e, 0xec4899, 0xfda4af], dir: 'up', count: 140 }, logo: '#f472b6', tag: '#fecdd3' },
    women_day: { sky: ['#3b0764', '#7e22ce', '#e879f9', '#fbcfe8'], fog: 0x581c87, hemi: [0xfdf4ff, 0x581c87], accents: [0xe879f9, 0xf472b6, 0xa855f7],
        particles: { kind: 'petal', colors: [0xf9a8d4, 0xf0abfc, 0xfda4af], dir: 'down', count: 200 }, logo: '#f0abfc', tag: '#fbcfe8' },
    vn_women_day: { sky: ['#4c0519', '#be123c', '#fb7185', '#fde68a'], fog: 0x881337, hemi: [0xfff1f2, 0x881337], accents: [0xf43f5e, 0xfb7185, 0xfacc15],
        particles: { kind: 'petal', colors: [0xfda4af, 0xfb7185, 0xfef08a], dir: 'down', count: 200 }, logo: '#fb7185', tag: '#fef3c7' },
    children_day: { sky: ['#0c4a6e', '#0284c7', '#7dd3fc', '#fef9c3'], fog: 0x0369a1, hemi: [0xffffff, 0x0369a1], accents: [0xfacc15, 0x22c55e, 0xf472b6],
        particles: { kind: 'confetti', colors: [0xef4444, 0xfacc15, 0x22c55e, 0x3b82f6, 0xa855f7, 0xf472b6], dir: 'down', count: 220 }, logo: '#facc15', tag: '#a5f3fc' },
    teachers_day: { sky: ['#1e3a8a', '#3b82f6', '#93c5fd', '#fef3c7'], fog: 0x1e40af, hemi: [0xffffff, 0x1e3a8a], accents: [0xf43f5e, 0xfacc15, 0x60a5fa],
        particles: { kind: 'petal', colors: [0xfda4af, 0xfde68a, 0xffffff], dir: 'down', count: 160 }, logo: '#f43f5e', tag: '#fde68a' },
    halloween: { sky: ['#030712', '#1e0b3a', '#581c87', '#ea580c'], fog: 0x1e0b3a, hemi: [0xfed7aa, 0x1e0b3a], accents: [0xf97316, 0xa855f7, 0x22c55e],
        particles: { kind: 'ember', colors: [0xf97316, 0xfb923c, 0xa855f7], dir: 'up', count: 160 }, logo: '#f97316', tag: '#c084fc' },
    mega_sale: { sky: ['#4a044e', '#a21caf', '#f43f5e', '#fb923c'], fog: 0x701a75, hemi: [0xfff7ed, 0x701a75], accents: [0xf43f5e, 0xfacc15, 0x22d3ee],
        particles: { kind: 'confetti', colors: [0xfacc15, 0xf43f5e, 0x22d3ee, 0xffffff], dir: 'down', count: 240 }, logo: '#fde047', tag: '#ffffff' },
    spring: { sky: ['#1e3a8a', '#6366f1', '#f9a8d4', '#fef3c7'], fog: 0x6d28d9, hemi: [0xfff7ed, 0x166534], accents: [0xf472b6, 0x4ade80, 0xa78bfa],
        particles: { kind: 'petal', colors: [0xfbcfe8, 0xf9a8d4, 0xffffff], dir: 'down', count: 220 }, logo: '#f472b6', tag: '#bbf7d0' },
    summer: { sky: ['#075985', '#0ea5e9', '#7dd3fc', '#fef9c3'], fog: 0x0369a1, hemi: [0xffffff, 0x0e7490], accents: [0xfacc15, 0x22d3ee, 0xfb923c],
        particles: { kind: 'spark', colors: [0xfde047, 0xffffff, 0x67e8f9], dir: 'up', count: 140 }, logo: '#facc15', tag: '#ffffff' },
    autumn: { sky: ['#431407', '#9a3412', '#ea580c', '#fde68a'], fog: 0x7c2d12, hemi: [0xffedd5, 0x78350f], accents: [0xf97316, 0xfacc15, 0xdc2626],
        particles: { kind: 'leaf', colors: [0xf97316, 0xdc2626, 0xca8a04, 0x92400e], dir: 'down', count: 200 }, logo: '#fb923c', tag: '#fde68a' },
    winter: { sky: ['#0f172a', '#1e293b', '#475569', '#cbd5e1'], fog: 0x334155, hemi: [0xe0f2fe, 0x334155], accents: [0x60a5fa, 0xfacc15, 0x22d3ee],
        particles: { kind: 'snow', colors: [0xffffff, 0xe2e8f0], dir: 'down', count: 220 }, logo: '#7dd3fc', tag: '#e0f2fe' },
};

/** Cấu hình hình ảnh (bầu trời, ánh sáng, hạt) của theme — dùng trước khi dựng phòng. */
export function seasonLook(theme) {
    return LOOKS[theme?.key] ?? LOOKS.winter;
}

// ---------- Texture hạt ----------
export function particleTexture(kind) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 64;
    const c = canvas.getContext('2d');
    c.fillStyle = '#fff';
    c.translate(32, 32);
    if (kind === 'petal') {
        c.rotate(0.6);
        c.beginPath(); c.ellipse(0, 0, 24, 13, 0, 0, Math.PI * 2); c.fill();
    } else if (kind === 'leaf') {
        c.rotate(-0.5);
        c.beginPath(); c.moveTo(0, -28); c.quadraticCurveTo(24, -4, 0, 28); c.quadraticCurveTo(-24, -4, 0, -28); c.fill();
    } else if (kind === 'heart') {
        c.beginPath(); c.moveTo(0, 22);
        c.bezierCurveTo(-30, 2, -22, -26, 0, -10); c.bezierCurveTo(22, -26, 30, 2, 0, 22); c.fill();
    } else if (kind === 'confetti') {
        c.rotate(0.4); c.fillRect(-12, -22, 24, 44);
    } else if (kind === 'snow') {
        const g = c.createRadialGradient(0, 0, 0, 0, 0, 30);
        g.addColorStop(0, 'rgba(255,255,255,1)'); g.addColorStop(0.45, 'rgba(255,255,255,.85)'); g.addColorStop(1, 'rgba(255,255,255,0)');
        c.fillStyle = g; c.fillRect(-32, -32, 64, 64);
    } else { // spark / ember: chấm sáng mềm
        const g = c.createRadialGradient(0, 0, 0, 0, 0, 30);
        g.addColorStop(0, 'rgba(255,255,255,1)'); g.addColorStop(0.3, 'rgba(255,255,255,.7)'); g.addColorStop(1, 'rgba(255,255,255,0)');
        c.fillStyle = g; c.fillRect(-32, -32, 64, 64);
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

/**
 * Bộ trang trí cho theme. h = helpers dựng hình của office.js: { mat, glow, mesh, box, cyl, neonSign, canvasTexture }.
 */
export function createSeason(theme, h) {
    const key = theme?.key ?? 'winter';
    const look = seasonLook(theme);
    const { mat, glow, mesh, box, cyl, neonSign, canvasTexture } = h;
    let anim = []; // hàm cập nhật hoạt ảnh của đồ trang trí (đèn nháy, bóng bay…)
    let room = null, D = 30, W = 52;

    const shine = (color, emissive = 0.5, extra = {}) => new THREE.MeshStandardMaterial({ color, emissive: color, emissiveIntensity: emissive, roughness: 0.35, ...extra });
    const add = (o, x = 0, y = 0, z = 0) => { o.position.set(x, y, z); room.add(o); return o; };
    const str = (x, y0, y1, z) => add(cyl(0.012, 0.012, y1 - y0, mat(0x1f2937), 0, 0, 0, 5), x, (y0 + y1) / 2, z);
    const backZ = () => -D / 2 + 0.22;
    const rnd = (seed) => { const s = Math.sin(seed * 12.9898) * 43758.5453; return s - Math.floor(s); };

    // ===== Đồ trang trí dùng chung =====
    function lantern(color, x, y, z, s = 1) { // đèn lồng tròn
        const g = new THREE.Group();
        const body = mesh(new THREE.SphereGeometry(0.42, 20, 14), shine(color, 0.7), 0, 0, 0, false);
        body.scale.set(1, 0.82, 1);
        g.add(body);
        for (const yy of [0.36, -0.36]) g.add(cyl(0.2, 0.2, 0.1, shine(0xfacc15, 0.3, { metalness: 0.6 }), 0, yy, 0, 16));
        g.add(cyl(0.015, 0.015, 0.35, mat(0xfacc15), 0, -0.58, 0, 5));
        g.add(mesh(new THREE.ConeGeometry(0.07, 0.25, 8), mat(0xfacc15), 0, -0.82, 0, false));
        g.scale.setScalar(s);
        add(g, x, y, z);
        str(x, y + 0.4 * s, 6.6, z);
        const ph = x * 0.7 + z;
        anim.push((dt, t) => { g.rotation.z = Math.sin(t * 1.3 + ph) * 0.06; });
        return g;
    }
    function starShape(r1 = 0.5, r2 = 0.22, n = 5) {
        const s = new THREE.Shape();
        for (let i = 0; i <= n * 2; i++) {
            const r = i % 2 ? r2 : r1, a = (i / (n * 2)) * Math.PI * 2 + Math.PI / 2;
            i ? s.lineTo(Math.cos(a) * r, Math.sin(a) * r) : s.moveTo(Math.cos(a) * r, Math.sin(a) * r);
        }
        return s;
    }
    function star(color, size = 1, emissive = 1.2) {
        const geo = new THREE.ExtrudeGeometry(starShape(0.5 * size, 0.22 * size), { depth: 0.1 * size, bevelEnabled: true, bevelThickness: 0.03, bevelSize: 0.03, bevelSegments: 1 });
        geo.center();
        return mesh(geo, shine(color, emissive), 0, 0, 0, false);
    }
    function starLantern(color, x, y, z, hanging = true) { // đèn ông sao Trung Thu (treo trần hoặc cầm trên cán)
        const s = star(color, 1.3, 0.9);
        add(s, x, y, z);
        if (hanging) str(x, y + 0.6, 6.6, z);
        add(cyl(0.02, 0.02, 0.7, mat(0x92400e), 0, 0, 0, 5), x, y - 0.75, z);
        const ph = x + z * 0.3;
        anim.push((dt, t) => { s.rotation.y = Math.sin(t * 0.9 + ph) * 0.6; });
    }
    function heartShape(r = 0.5) {
        const s = new THREE.Shape();
        s.moveTo(0, -r * 0.9);
        s.bezierCurveTo(-r * 1.4, -r * 0.05, -r * 1.0, r * 1.05, 0, r * 0.45);
        s.bezierCurveTo(r * 1.0, r * 1.05, r * 1.4, -r * 0.05, 0, -r * 0.9);
        return s;
    }
    function balloon(color, x, y, z, heart = false) {
        let b;
        if (heart) {
            const geo = new THREE.ExtrudeGeometry(heartShape(0.42), { depth: 0.22, bevelEnabled: true, bevelThickness: 0.08, bevelSize: 0.08, bevelSegments: 3 });
            geo.center();
            b = mesh(geo, new THREE.MeshStandardMaterial({ color, roughness: 0.2, metalness: 0.15 }), 0, 0, 0, false);
        } else {
            b = mesh(new THREE.SphereGeometry(0.4, 20, 16), new THREE.MeshStandardMaterial({ color, roughness: 0.18, metalness: 0.15 }), 0, 0, 0, false);
            b.scale.set(1, 1.18, 1);
        }
        const g = new THREE.Group();
        g.add(b);
        g.add(cyl(0.006, 0.006, y - 0.4, mat(0xe5e7eb), 0, -(y - 0.4) / 2 - 0.45, 0, 4));
        add(g, x, y, z);
        const ph = x * 1.7 + z * 0.9;
        anim.push((dt, t) => { g.position.y = y + Math.sin(t * 1.4 + ph) * 0.08; g.rotation.z = Math.sin(t * 0.9 + ph) * 0.05; });
    }
    function balloonBunch(colors, x, z, heart = false) {
        colors.forEach((c, i) => balloon(c, x + Math.cos(i * 2.1) * 0.45, 2.3 + (i % 3) * 0.35, z + Math.sin(i * 2.1) * 0.45, heart && i % 2 === 0));
        add(box(0.3, 0.15, 0.3, mat(0x475569)), x, 0.08, z);
    }
    function gift(x, z, s, color, ribbon) {
        const g = new THREE.Group();
        g.add(box(s, s * 0.8, s, mat(color, { roughness: 0.45 }), 0, s * 0.4, 0));
        g.add(box(s * 1.02, s * 0.82, s * 0.16, mat(ribbon), 0, s * 0.4, 0));
        g.add(box(s * 0.16, s * 0.82, s * 1.02, mat(ribbon), 0, s * 0.4, 0));
        for (const r of [-0.6, 0.6]) {
            const bow = mesh(new THREE.TorusGeometry(s * 0.14, s * 0.04, 8, 16), mat(ribbon), 0, s * 0.86, 0, false);
            bow.rotation.set(0, r, Math.PI / 2 + r);
            g.add(bow);
        }
        g.rotation.y = rnd(x + z) * 1.2;
        add(g, x, 0, z);
    }
    function bunting(x0, x1, z, y, colors) { // dây cờ đuôi nheo
        const n = Math.round(Math.abs(x1 - x0) / 0.7);
        const tri = new THREE.Shape();
        tri.moveTo(-0.25, 0); tri.lineTo(0.25, 0); tri.lineTo(0, -0.45); tri.lineTo(-0.25, 0);
        const geo = new THREE.ShapeGeometry(tri);
        const mats = colors.map((c) => new THREE.MeshStandardMaterial({ color: c, side: THREE.DoubleSide, roughness: 0.7 }));
        for (let i = 0; i <= n; i++) {
            const k = i / n, x = x0 + (x1 - x0) * k, yy = y - Math.sin(k * Math.PI) * 0.6;
            const f = new THREE.Mesh(geo, mats[i % mats.length]);
            add(f, x, yy, z);
            const ph = i * 0.7;
            anim.push((dt, t) => { f.rotation.x = Math.sin(t * 2 + ph) * 0.2; });
        }
        // dây treo (đoạn thẳng nối các điểm)
        const pts = [];
        for (let i = 0; i <= 24; i++) { const k = i / 24; pts.push(new THREE.Vector3(x0 + (x1 - x0) * k, y - Math.sin(k * Math.PI) * 0.6, z)); }
        room.add(new THREE.Line(new THREE.BufferGeometry().setFromPoints(pts), new THREE.LineBasicMaterial({ color: 0x334155 })));
    }
    function stringLights(y, colors, z = backZ() + 0.05) { // dây đèn nháy dọc tường sau
        const bulbs = [];
        for (let x = -W / 2 + 1; x <= W / 2 - 1; x += 0.8) {
            const i = bulbs.length;
            const yy = y - Math.abs(Math.sin((x / 4) * Math.PI)) * 0.25;
            const b = add(mesh(new THREE.SphereGeometry(0.07, 8, 6), glow(colors[i % colors.length], 2.2), 0, 0, 0, false), x, yy, z);
            bulbs.push(b);
        }
        anim.push((dt, t) => bulbs.forEach((b, i) => { b.material.emissiveIntensity = (Math.sin(t * 3 + i * 1.7) > 0 ? 2.6 : 0.5); }));
    }
    function wallBanner(text, x, y, w, hgt, bg, fg, vertical = false, font = 'bold') {
        const { tex } = canvasTexture(vertical ? 160 : 1024, vertical ? 640 : 160, (c, cw, ch) => {
            const g = c.createLinearGradient(0, 0, cw, ch);
            g.addColorStop(0, bg[0]); g.addColorStop(1, bg[1] ?? bg[0]);
            c.fillStyle = g; c.fillRect(0, 0, cw, ch);
            c.strokeStyle = fg; c.lineWidth = 8; c.strokeRect(10, 10, cw - 20, ch - 20);
            c.fillStyle = fg; c.textAlign = 'center'; c.textBaseline = 'middle';
            if (vertical) {
                const words = text.split(' ');
                c.font = `${font} 58px "Segoe UI", system-ui, sans-serif`;
                words.forEach((wd, i) => c.fillText(wd, cw / 2, (ch / (words.length + 1)) * (i + 1), cw - 24));
            } else {
                c.font = `${font} 84px "Segoe UI", system-ui, sans-serif`;
                c.fillText(text, cw / 2, ch / 2 + 4, cw - 40);
            }
        });
        const m = new THREE.Mesh(new THREE.PlaneGeometry(w, hgt), new THREE.MeshStandardMaterial({ map: tex, roughness: 0.6 }));
        return add(m, x, y, backZ() + 0.04);
    }
    function crownTree(x, z, { colors, trunk = 0x6b3e1f, height = 4.4, spread = 2.0, count = 260, size = 0.13, pot = 0xb91c1c, potBand = 0xfacc15, branches = 5 }) {
        // Cây có tán là các bông/lá nhỏ (mai, đào, cây thu, cây đông phủ sương)
        const g = new THREE.Group();
        if (pot) {
            g.add(cyl(0.55, 0.42, 0.75, mat(pot, { roughness: 0.4 }), 0, 0.37, 0));
            if (potBand) g.add(cyl(0.57, 0.57, 0.1, mat(potBand, { metalness: 0.5, roughness: 0.3 }), 0, 0.62, 0));
        }
        const base = pot ? 0.7 : 0;
        g.add(cyl(0.09, 0.14, height * 0.55, mat(trunk), 0, base + height * 0.27, 0, 8));
        const tips = [];
        for (let i = 0; i < branches; i++) {
            const a = (i / branches) * Math.PI * 2 + 0.4, len = height * 0.42;
            const br = cyl(0.03, 0.06, len, mat(trunk), 0, 0, 0, 6);
            const tilt = 0.55 + (i % 2) * 0.25;
            br.position.set(Math.cos(a) * Math.sin(tilt) * len / 2, base + height * 0.5 + Math.cos(tilt) * len / 2, Math.sin(a) * Math.sin(tilt) * len / 2);
            br.rotation.set(Math.sin(a) * tilt, 0, -Math.cos(a) * tilt);
            g.add(br);
            tips.push(new THREE.Vector3(Math.cos(a) * Math.sin(tilt) * len, base + height * 0.5 + Math.cos(tilt) * len, Math.sin(a) * Math.sin(tilt) * len));
        }
        const inst = new THREE.InstancedMesh(new THREE.IcosahedronGeometry(size, 0), new THREE.MeshStandardMaterial({ roughness: 0.6, emissive: 0x000000 }), count);
        const m4 = new THREE.Matrix4(), col = new THREE.Color();
        for (let i = 0; i < count; i++) {
            const tip = tips[i % tips.length], r = rnd(i + x) * spread * 0.6, a = rnd(i * 3 + z) * Math.PI * 2, b = rnd(i * 7) * Math.PI;
            m4.makeTranslation(tip.x * (0.4 + rnd(i * 5) * 0.7) + Math.cos(a) * Math.sin(b) * r, tip.y * (0.8 + rnd(i * 11) * 0.3) + Math.cos(b) * r * 0.6, tip.z * (0.4 + rnd(i * 5) * 0.7) + Math.sin(a) * Math.sin(b) * r);
            inst.setMatrixAt(i, m4);
            inst.setColorAt(i, col.setHex(colors[i % colors.length]));
        }
        inst.castShadow = true;
        g.add(inst);
        add(g, x, 0, z);
        return g;
    }
    function xmasTree(x, z, s = 1) {
        const g = new THREE.Group();
        g.add(cyl(0.2, 0.25, 0.6, mat(0x78350f), 0, 0.3, 0, 8));
        const green = mat(0x166534, { roughness: 0.8, flatShading: true });
        [[1.7, 1.6, 1.3], [1.35, 1.4, 2.2], [1.0, 1.2, 3.0], [0.62, 1.0, 3.7]].forEach(([r, hh, y]) => g.add(mesh(new THREE.ConeGeometry(r, hh, 10), green, 0, y, 0)));
        const top = star(0xfacc15, 0.9, 1.6);
        top.position.y = 4.45;
        g.add(top);
        const balls = [];
        const cols = [0xef4444, 0xfacc15, 0x3b82f6, 0xe2e8f0, 0xec4899];
        for (let i = 0; i < 46; i++) {
            const y = 1.0 + rnd(i) * 3.0, r = (1.75 - (y - 0.9) * 0.4) * 0.92, a = rnd(i * 3) * Math.PI * 2;
            const ball = mesh(new THREE.SphereGeometry(i % 3 ? 0.08 : 0.12, 10, 8), i % 3 ? glow(cols[i % cols.length], 1.8) : new THREE.MeshStandardMaterial({ color: cols[i % cols.length], metalness: 0.7, roughness: 0.2 }), Math.cos(a) * r, y, Math.sin(a) * r, false);
            g.add(ball);
            if (i % 3) balls.push(ball);
        }
        g.scale.setScalar(s);
        add(g, x, 0, z);
        anim.push((dt, t) => { balls.forEach((b, i) => { b.material.emissiveIntensity = 1 + Math.max(0, Math.sin(t * 2.5 + i)) * 2; }); top.rotation.y = t * 0.8; });
        gift(x - 1.2 * s, z + 1.1 * s, 0.55, 0xdc2626, 0xfacc15);
        gift(x + 1.1 * s, z + 1.0 * s, 0.45, 0x16a34a, 0xffffff);
        gift(x + 0.1 * s, z + 1.5 * s, 0.38, 0x2563eb, 0xfacc15);
    }
    function snowman(x, z) {
        const g0 = room; room = new THREE.Group(); const sm = room;
        const white = mat(0xffffff, { roughness: 0.9 });
        add(mesh(new THREE.SphereGeometry(0.6, 20, 16), white), x, 0.55, z);
        add(mesh(new THREE.SphereGeometry(0.42, 20, 16), white), x, 1.35, z);
        add(mesh(new THREE.SphereGeometry(0.3, 20, 16), white), x, 1.95, z);
        const nose = add(mesh(new THREE.ConeGeometry(0.05, 0.28, 8), mat(0xf97316)), x, 1.95, z + 0.4);
        nose.rotation.x = Math.PI / 2;
        for (const s of [-1, 1]) add(mesh(new THREE.SphereGeometry(0.035, 8, 6), mat(0x111827)), x + s * 0.1, 2.04, z + 0.27);
        add(cyl(0.32, 0.32, 0.12, mat(0xdc2626), 0, 0, 0, 16), x, 1.66, z);
        add(cyl(0.2, 0.2, 0.32, mat(0x111827), 0, 0, 0, 16), x, 2.36, z);
        add(cyl(0.32, 0.32, 0.04, mat(0x111827), 0, 0, 0, 16), x, 2.2, z);
        room = g0;
        sm.scale.setScalar(1.35); sm.position.set(x * -0.35, 0, z * -0.35); room.add(sm);
    }
    function pumpkin(x, z, s = 1) {
        const g = new THREE.Group();
        const body = mesh(new THREE.SphereGeometry(0.45, 14, 10), new THREE.MeshStandardMaterial({ color: 0xea580c, emissive: 0xf97316, emissiveIntensity: 0.35, roughness: 0.6, flatShading: true }), 0, 0.36, 0);
        body.scale.set(1.2, 0.85, 1.2);
        g.add(body);
        g.add(cyl(0.05, 0.07, 0.2, mat(0x3f6212), 0, 0.8, 0, 6));
        for (const ex of [-0.15, 0.15]) {
            const eye = mesh(new THREE.ConeGeometry(0.07, 0.12, 3), glow(0xfde047, 3), ex, 0.45, 0.5, false);
            eye.rotation.x = Math.PI / 2;
            g.add(eye);
        }
        g.add(box(0.3, 0.05, 0.02, glow(0xfde047, 3), 0, 0.27, 0.5));
        g.scale.setScalar(s);
        g.rotation.y = rnd(x) * 0.8 - 0.4;
        add(g, x, 0, z);
    }
    function flag(x, z, hgt = 3.2) {
        add(cyl(0.04, 0.05, hgt, mat(0xd1d5db, { metalness: 0.6 })), x, hgt / 2, z);
        add(mesh(new THREE.SphereGeometry(0.08, 10, 8), mat(0xfacc15, { metalness: 0.6 })), x, hgt + 0.05, z);
        const { tex } = canvasTexture(300, 200, (c, w, hh) => {
            c.fillStyle = '#da251d'; c.fillRect(0, 0, w, hh);
            c.fillStyle = '#ffde00'; c.beginPath();
            for (let i = 0; i <= 10; i++) { const r = i % 2 ? 24 : 60, a = (i / 10) * Math.PI * 2 - Math.PI / 2; c.lineTo(w / 2 + Math.cos(a) * r, hh / 2 + Math.sin(a) * r); }
            c.fill();
        });
        const geo = new THREE.PlaneGeometry(1.5, 1, 12, 1);
        const f = new THREE.Mesh(geo, new THREE.MeshStandardMaterial({ map: tex, side: THREE.DoubleSide, roughness: 0.7 }));
        add(f, x + 0.78, hgt - 0.55, z);
        const base = geo.attributes.position.array.slice();
        anim.push((dt, t) => {
            const p = geo.attributes.position.array;
            for (let i = 0; i < p.length; i += 3) p[i + 2] = Math.sin(t * 4 + base[i] * 3 + x) * 0.08 * (base[i] + 0.75);
            geo.attributes.position.needsUpdate = true;
        });
    }
    function bouquet(x, z, colors) {
        add(cyl(0.22, 0.16, 0.55, mat(0xe2e8f0, { roughness: 0.2, metalness: 0.1, transparent: true, opacity: 0.75 })), x, 0.28, z);
        for (let i = 0; i < 9; i++) {
            const a = i * 2.4, r = i ? 0.22 : 0;
            const fx = x + Math.cos(a) * r, fz = z + Math.sin(a) * r, fy = 1.0 + rnd(i + x) * 0.25;
            add(cyl(0.012, 0.012, fy - 0.3, mat(0x15803d)), fx, (fy + 0.3) / 2, fz);
            add(mesh(new THREE.DodecahedronGeometry(0.13, 0), mat(colors[i % colors.length], { roughness: 0.5 })), fx, fy, fz);
        }
    }
    function banhChung(x, z, n = 3) {
        for (let i = 0; i < n; i++) {
            const g = new THREE.Group();
            g.add(box(0.55, 0.22, 0.55, mat(0x15803d, { roughness: 0.8 }), 0, 0.11, 0));
            for (const r of [0.12, -0.12]) { g.add(box(0.57, 0.23, 0.025, mat(0xfef3c7), 0, 0.11, r)); g.add(box(0.025, 0.23, 0.57, mat(0xfef3c7), r, 0.11, 0)); }
            g.position.set(x + (i % 2) * 0.1, i * 0.23, z);
            g.rotation.y = i * 0.35;
            room.add(g);
        }
    }
    function mooncakes(x, z) {
        add(cyl(0.7, 0.6, 0.06, mat(0xfef3c7, { roughness: 0.3 })), x, 0.78, z);
        add(cyl(0.05, 0.25, 0.75, mat(0x7c2d12)), x, 0.38, z);
        for (let i = 0; i < 4; i++) {
            const c = add(cyl(0.18, 0.18, 0.12, mat(0xb45309, { roughness: 0.5 }), 0, 0, 0, 16), x + Math.cos(i * 1.57) * 0.33, 0.87, z + Math.sin(i * 1.57) * 0.33);
            c.rotation.y = i;
        }
        add(cyl(0.18, 0.18, 0.12, mat(0xca8a04), 0, 0, 0, 16), x, 0.99, z);
    }
    function books(x, z) {
        [0x2563eb, 0xdc2626, 0x16a34a, 0xfacc15, 0x7c3aed].forEach((c, i) => {
            const b = add(box(0.75 - i * 0.04, 0.14, 0.5, mat(c)), x, 0.07 + i * 0.14, z);
            b.rotation.y = (i % 2 ? 1 : -1) * 0.12;
        });
    }
    function saleTag(text, color, x, y, z) {
        const { tex } = canvasTexture(256, 160, (c, w, hh) => {
            c.fillStyle = color; c.beginPath(); c.moveTo(40, 0); c.lineTo(w, 0); c.lineTo(w, hh); c.lineTo(40, hh); c.lineTo(0, hh / 2); c.closePath(); c.fill();
            c.fillStyle = '#fff'; c.beginPath(); c.arc(34, hh / 2, 10, 0, Math.PI * 2); c.fill();
            c.font = 'bold 64px "Segoe UI", system-ui, sans-serif'; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText(text, w / 2 + 20, hh / 2 + 4);
        });
        const m = new THREE.Mesh(new THREE.PlaneGeometry(1.4, 0.875), new THREE.MeshStandardMaterial({ map: tex, transparent: true, side: THREE.DoubleSide, emissive: 0xffffff, emissiveMap: tex, emissiveIntensity: 0.25 }));
        add(m, x, y, z);
        str(x, y + 0.44, 6.6, z);
        const ph = x;
        anim.push((dt, t) => { m.rotation.y = Math.sin(t * 0.8 + ph) * 0.5; });
    }
    function shoppingBag(x, z, color) {
        add(box(0.5, 0.6, 0.22, mat(color, { roughness: 0.5 })), x, 0.3, z);
        const handle = add(mesh(new THREE.TorusGeometry(0.12, 0.015, 6, 16, Math.PI), mat(0x111827)), x, 0.6, z);
        handle.rotation.y = 0;
    }
    function sunflower(x, z) {
        add(cyl(0.3, 0.24, 0.5, mat(0x92400e)), x, 0.25, z);
        add(cyl(0.025, 0.025, 1.5, mat(0x15803d), 0, 0, 0, 6), x, 1.2, z);
        const head = new THREE.Group();
        head.add(cyl(0.16, 0.16, 0.06, mat(0x451a03), 0, 0, 0, 16));
        for (let i = 0; i < 12; i++) {
            const p = mesh(new THREE.SphereGeometry(0.1, 8, 6), mat(0xfacc15), Math.cos(i * 0.52) * 0.24, 0, Math.sin(i * 0.52) * 0.24, false);
            p.scale.set(1.6, 0.3, 0.7);
            p.rotation.y = -i * 0.52;
            head.add(p);
        }
        head.rotation.x = Math.PI / 2 - 0.3;
        add(head, x, 1.95, z + 0.05);
    }
    function umbrella(x, z) {
        add(cyl(0.035, 0.035, 2.6, mat(0xf8fafc)), x, 1.3, z);
        const top = add(mesh(new THREE.ConeGeometry(1.6, 0.6, 12, 1, true), new THREE.MeshStandardMaterial({ color: 0xf97316, side: THREE.DoubleSide, roughness: 0.6, flatShading: true })), x, 2.7, z);
        const stripes = add(mesh(new THREE.ConeGeometry(1.61, 0.6, 12, 1, true, 0, Math.PI / 3), new THREE.MeshStandardMaterial({ color: 0xffffff, side: THREE.DoubleSide, roughness: 0.6 })), x, 2.7, z);
        stripes.rotation.y = top.rotation.y + 1;
    }
    function discoBall(x, y, z) {
        const b = add(mesh(new THREE.IcosahedronGeometry(0.7, 2), new THREE.MeshStandardMaterial({ color: 0xe5e7eb, metalness: 1, roughness: 0.15, flatShading: true, emissive: 0x6d28d9, emissiveIntensity: 0.15 })), x, y, z);
        str(x, y + 0.7, 6.6, z);
        anim.push((dt, t) => { b.rotation.y = t * 0.8; });
    }
    function champagneTower(x, z) { // tháp ly sâm-panh trên bàn tiệc
        add(box(1.6, 0.9, 0.9, mat(0x111827, { roughness: 0.5 })), x, 0.45, z);
        add(box(1.7, 0.04, 1.0, mat(0xeab308, { metalness: 0.8, roughness: 0.3 })), x, 0.92, z);
        const glass = new THREE.MeshStandardMaterial({ color: 0xfef3c7, transparent: true, opacity: 0.55, roughness: 0.1, metalness: 0.2 });
        const wine = glow(0xfacc15, 0.6);
        [[3, 0.22], [2, 0.22], [1, 0.22]].forEach(([n, s], lvl) => {
            for (let i = 0; i < n; i++) for (let j = 0; j < n; j++) {
                const gx = x + (i - (n - 1) / 2) * s, gz = z + (j - (n - 1) / 2) * s, gy = 0.94 + lvl * 0.26;
                add(cyl(0.012, 0.012, 0.12, glass), gx, gy + 0.06, gz);
                add(mesh(new THREE.ConeGeometry(0.09, 0.14, 12, 1, true), glass, 0, 0, 0, false), gx, gy + 0.19, gz).rotation.x = Math.PI;
                add(mesh(new THREE.SphereGeometry(0.06, 8, 6), wine, 0, 0, 0, false), gx, gy + 0.2, gz);
            }
        });
    }
    function stage(x, z) { // sân khấu nhỏ + micro cho MC / bốc thăm trúng thưởng
        add(box(4.2, 0.3, 2, mat(0x1c1917, { roughness: 0.6 })), x, 0.15, z);
        add(box(4.3, 0.06, 2.1, mat(0xeab308, { metalness: 0.7, roughness: 0.3 })), x, 0.31, z);
        add(cyl(0.02, 0.02, 1.4, mat(0x9ca3af, { metalness: 0.8 })), x, 1.0, z);
        add(mesh(new THREE.SphereGeometry(0.07, 10, 8), mat(0x111827), 0, 0, 0, false), x, 1.74, z);
        const spots = [-1.6, 1.6].map((dx) => add(mesh(new THREE.ConeGeometry(0.9, 4, 16, 1, true), new THREE.MeshBasicMaterial({ color: 0xfde68a, transparent: true, opacity: 0.12, side: THREE.DoubleSide, depthWrite: false }), 0, 0, 0, false), x + dx, 2.3, z));
        anim.push((dt, t) => spots.forEach((s, i) => { s.rotation.z = Math.sin(t * 0.9 + i * 2) * 0.35; }));
    }
    function sideSign(text, color, x, y, w = 6, hh = 1) {
        const s = neonSign(text, color, w, hh, 'bold 96px "Segoe UI", system-ui, sans-serif');
        return add(s, x, y, backZ() + 0.06);
    }

    // ===== Bố trí theo theme =====
    // Vị trí trống trong phòng: hai bên logo (x ≈ ±6.3..±9.5) trên tường sau, lối đi giữa (x ≈ ±7.5),
    // dải trước trường quay (z ≈ D/2 − 1.2) và hai góc trước.
    const DECOR = {
        tet() {
            crownTree(-9.2, -D / 2 + 2.1, { colors: [0xfacc15, 0xfde047, 0xeab308, 0xfef08a] });   // cây mai vàng
            crownTree(9.2, -D / 2 + 2.1, { colors: [0xf9a8d4, 0xf472b6, 0xfbcfe8, 0xec4899] });   // cây đào hồng
            wallBanner('AN KHANG THỊNH VƯỢNG', -6.4, 2.6, 0.8, 3.2, ['#b91c1c', '#991b1b'], '#facc15', true);
            wallBanner('VẠN SỰ NHƯ Ý', 6.4, 2.6, 0.8, 3.2, ['#b91c1c', '#991b1b'], '#facc15', true);
            for (let z = -D / 2 + 4; z < D / 2 - 3; z += 4.5) { lantern(0xdc2626, -7.5, 5.2, z); lantern(0xdc2626, 7.5, 5.2, z); }
            for (const x of [-22, -12, 12, 22]) lantern(0xef4444, x, 5.6, -D / 2 + 1.3, 1.2);
            stringLights(5.95, [0xfacc15, 0xef4444]);
            banhChung(-10.5, D / 2 - 1.3); banhChung(10.5, D / 2 - 1.3, 2);
            gift(-8.6, D / 2 - 1.2, 0.5, 0xdc2626, 0xfacc15); gift(8.6, D / 2 - 1.2, 0.5, 0xdc2626, 0xfacc15);
        },
        new_year() {
            sideSign(String(theme.year ?? new Date().getFullYear() + 1), '#fde047', -8.2, 2.6, 4.5, 1.6);
            sideSign('🎉 COUNTDOWN', '#e2e8f0', 8.2, 2.6, 5, 1);
                        const gold = [0xfacc15, 0xe5e7eb, 0x111827, 0xfacc15, 0xe5e7eb];
            balloonBunch(gold, -8.5, -D / 2 + 2.2); balloonBunch(gold, 8.5, -D / 2 + 2.2);
            balloonBunch(gold, -10.5, D / 2 - 1.4); balloonBunch(gold, 10.5, D / 2 - 1.4);
            stringLights(5.95, [0xfacc15, 0xe2e8f0, 0xc084fc]);
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, [0xfacc15, 0xe5e7eb, 0x111827]);
        },
        year_end_party() {
            sideSign('YEAR END PARTY', '#fbbf24', -8.2, 2.9, 5, 1);
            sideSign('TẤT NIÊN ' + String(theme.year ?? new Date().getFullYear() - 1), '#f8fafc', 8.2, 2.9, 5, 1);
            sideSign('🎁 LUCKY DRAW', '#c4b5fd', 8.2, 1.7, 4, 0.8);
            discoBall(0, 5.6, -D / 2 + 3.5);
            stage(-8.5, -D / 2 + 2.4);
            champagneTower(8.5, -D / 2 + 2.4);
            const party = [0xeab308, 0x111827, 0xf8fafc, 0xeab308, 0x7c3aed];
            balloonBunch(party, -10.5, D / 2 - 1.4); balloonBunch(party, 10.5, D / 2 - 1.4);
            gift(-8.6, D / 2 - 1.2, 0.55, 0x111827, 0xeab308); gift(-9.4, D / 2 - 0.9, 0.4, 0x7c3aed, 0xfde68a);
            gift(8.6, D / 2 - 1.2, 0.55, 0xeab308, 0x111827); gift(9.4, D / 2 - 0.9, 0.4, 0xf8fafc, 0xeab308);
            for (let z = -D / 2 + 4; z < D / 2 - 3; z += 4.5) { lantern(0xeab308, -7.5, 5.4, z, 0.6); lantern(0x7c3aed, 7.5, 5.4, z, 0.6); }
            stringLights(5.95, [0xfbbf24, 0xf8fafc, 0xa78bfa]);
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, [0xeab308, 0x111827, 0xf8fafc]);
        },
        christmas() {
            xmasTree(-9.2, -D / 2 + 2.6, 1.3);
            snowman(9.2, -D / 2 + 2.4);
            gift(8, -D / 2 + 2.6, 0.45, 0x16a34a, 0xef4444);
            stringLights(5.95, [0xef4444, 0x22c55e, 0xfacc15, 0x3b82f6]);
            for (const [x, c] of [[-6.4, 0x166534], [6.4, 0x166534]]) { // vòng nguyệt quế
                const wr = add(mesh(new THREE.TorusGeometry(0.55, 0.16, 10, 24), mat(c, { roughness: 0.8, flatShading: true })), x, 3.2, backZ() + 0.15);
                wr.add(mesh(new THREE.SphereGeometry(0.1, 8, 6), glow(0xef4444, 1.5), 0, -0.55, 0.1, false));
            }
            for (let z = -D / 2 + 4; z < D / 2 - 3; z += 4.5) { lantern(0xef4444, -7.5, 5.5, z, 0.6); lantern(0x16a34a, 7.5, 5.5, z, 0.6); }
            gift(-10.5, D / 2 - 1.3, 0.6, 0xdc2626, 0xfacc15); gift(-9.6, D / 2 - 1.0, 0.4, 0x2563eb, 0xffffff);
            gift(10.5, D / 2 - 1.3, 0.6, 0x16a34a, 0xef4444); gift(9.6, D / 2 - 1.0, 0.4, 0xfacc15, 0xdc2626);
        },
        mid_autumn() {
            for (let z = -D / 2 + 4; z < D / 2 - 3; z += 4.5) { starLantern(0xef4444, -7.5, 4.9, z); starLantern(0xfacc15, 7.5, 4.9, z); }
            for (const [x, c] of [[-22, 0xef4444], [-12, 0xf97316], [12, 0xf97316], [22, 0xef4444]]) lantern(c, x, 5.6, -D / 2 + 1.3, 1.1);
            const moon = add(mesh(new THREE.SphereGeometry(1.5, 32, 24), new THREE.MeshBasicMaterial({ color: 0xfde68a, toneMapped: false }), 0, 0, 0, false), -8.6, 4.2, backZ() + 0.9);
            moon.scale.z = 0.25;
            const halo = add(mesh(new THREE.CircleGeometry(2.3, 40), new THREE.MeshBasicMaterial({ color: 0xfacc15, transparent: true, opacity: 0.25, toneMapped: false, depthWrite: false }), 0, 0, 0, false), -8.6, 4.2, backZ() + 0.5);
            anim.push((dt, t) => { halo.material.opacity = 0.2 + Math.sin(t * 1.5) * 0.08; });
            mooncakes(9.2, -D / 2 + 2.4);
            stringLights(5.95, [0xfacc15, 0xf97316]);
            starLantern(0xef4444, -10.5, 1.5, D / 2 - 1.4, false); starLantern(0xfacc15, 10.5, 1.5, D / 2 - 1.4, false);
        },
        hung_kings() { DECOR._national('GIỖ TỔ HÙNG VƯƠNG'); banhChung(9.2, -D / 2 + 2.4, 3); },
        reunification() { DECOR._national('THỐNG NHẤT NON SÔNG'); },
        national_day() { DECOR._national('ĐỘC LẬP – TỰ DO – HẠNH PHÚC'); },
        _national(motto) {
            for (const x of [-9.6, -7.6, 7.6, 9.6]) flag(x, -D / 2 + 1.8);
            wallBanner(motto, 0, 1.8, 7.5, 0.9, ['#b91c1c', '#dc2626'], '#fde047');
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, [0xdc2626, 0xfacc15]);
            
            flag(-10.5, D / 2 - 1.3, 2.6); flag(9.0, D / 2 - 1.3, 2.6);
        },
        valentine() {
            const pink = [0xf43f5e, 0xec4899, 0xfda4af, 0xffffff, 0xf43f5e];
            balloonBunch(pink, -8.6, -D / 2 + 2.2, true); balloonBunch(pink, 8.6, -D / 2 + 2.2, true);
            balloonBunch(pink, -10.5, D / 2 - 1.4, true); balloonBunch(pink, 10.5, D / 2 - 1.4, true);
            bouquet(-6.6, -D / 2 + 1.4, [0xe11d48, 0xf43f5e, 0xbe123c]); bouquet(6.6, -D / 2 + 1.4, [0xe11d48, 0xf43f5e, 0xbe123c]);
            stringLights(5.95, [0xf43f5e, 0xfda4af]);
        },
        women_day() { DECOR._flowers([0xf0abfc, 0xe879f9, 0xf9a8d4, 0xffffff], [0xe879f9, 0xf472b6, 0xffffff, 0xc084fc]); },
        vn_women_day() { DECOR._flowers([0xfb7185, 0xf43f5e, 0xfde68a, 0xffffff], [0xf43f5e, 0xfb7185, 0xfde047, 0xffffff]); },
        _flowers(flowers, balloons) {
            for (const [x, z] of [[-9, -D / 2 + 2], [9, -D / 2 + 2], [-6.6, -D / 2 + 1.4], [6.6, -D / 2 + 1.4], [-10.5, D / 2 - 1.3], [10.5, D / 2 - 1.3]]) bouquet(x, z, flowers);
            balloonBunch(balloons, -8, D / 2 - 1.6, true); balloonBunch(balloons, 8, D / 2 - 1.6, true);
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, flowers);
        },
        children_day() {
            const rainbow = [0xef4444, 0xfacc15, 0x22c55e, 0x3b82f6, 0xa855f7, 0xf472b6];
            balloonBunch(rainbow, -8.6, -D / 2 + 2.2); balloonBunch(rainbow, 8.6, -D / 2 + 2.2);
            balloonBunch(rainbow, -10.5, D / 2 - 1.4); balloonBunch(rainbow, 10.5, D / 2 - 1.4);
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, rainbow); 
            for (let i = 0; i < 6; i++) gift(-3 + i * 1.2, D / 2 - 1.0, 0.35, rainbow[i], 0xffffff);
        },
        teachers_day() {
            wallBanner('TÔN SƯ TRỌNG ĐẠO', 0, 1.8, 6.5, 0.85, ['#1d4ed8', '#2563eb'], '#fde68a');
            for (const [x, z] of [[-9, -D / 2 + 2], [9, -D / 2 + 2], [-10.5, D / 2 - 1.3], [10.5, D / 2 - 1.3]]) bouquet(x, z, [0xf43f5e, 0xfacc15, 0xffffff, 0xfb7185]);
            books(-7, -D / 2 + 1.6); books(7, -D / 2 + 1.6);
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, [0x2563eb, 0xfacc15, 0xf43f5e, 0xffffff]);
        },
        halloween() {
            for (const [x, z, s] of [[-9.4, -D / 2 + 2, 1.4], [-8, -D / 2 + 2.6, 0.9], [9.4, -D / 2 + 2, 1.4], [8, -D / 2 + 2.6, 0.9], [-10.5, D / 2 - 1.3, 1.1], [10.5, D / 2 - 1.3, 1.1], [-9.3, D / 2 - 1.0, 0.7], [9.3, D / 2 - 1.0, 0.7]]) pumpkin(x, z, s);
            for (let z = -D / 2 + 4; z < D / 2 - 3; z += 4.5) { lantern(0xf97316, -7.5, 5.5, z, 0.6); lantern(0x7e22ce, 7.5, 5.5, z, 0.6); }
            stringLights(5.95, [0xf97316, 0xa855f7, 0x22c55e]);
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, [0x111827, 0xf97316, 0x7e22ce]);
        },
        mega_sale() {
            sideSign('-50%', '#fde047', -8.3, 2.7, 3.8, 1.5);
            sideSign('FREESHIP', '#22d3ee', 8.3, 2.7, 4.5, 1.1);
            for (let z = -D / 2 + 4; z < D / 2 - 3; z += 4.5) { saleTag('SALE', '#e11d48', -7.5, 5.0, z); saleTag('-30%', '#f59e0b', 7.5, 5.0, z); }
            for (const [x, c] of [[-10.6, 0xe11d48], [-10, 0xf59e0b], [-9.4, 0x22d3ee], [9.4, 0xe11d48], [10, 0x7c3aed], [10.6, 0xf59e0b]]) shoppingBag(x, D / 2 - 1.3, c);
            gift(-9, -D / 2 + 2.3, 0.6, 0xe11d48, 0xfacc15); gift(9, -D / 2 + 2.3, 0.6, 0x7c3aed, 0xfacc15);
            stringLights(5.95, [0xfacc15, 0xf43f5e, 0x22d3ee]);
        },
        spring() {
            crownTree(-9.2, -D / 2 + 2.1, { colors: [0xfbcfe8, 0xf9a8d4, 0xffffff, 0xf472b6], pot: 0xf8fafc, potBand: 0xf472b6 });
            crownTree(9.2, -D / 2 + 2.1, { colors: [0xfbcfe8, 0xf9a8d4, 0xffffff, 0xf472b6], pot: 0xf8fafc, potBand: 0xf472b6 });
            for (const [x, z] of [[-10.5, D / 2 - 1.3], [10.5, D / 2 - 1.3], [-6.6, -D / 2 + 1.4], [6.6, -D / 2 + 1.4]]) bouquet(x, z, [0xf9a8d4, 0xfde68a, 0xffffff, 0xc4b5fd]);
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, [0xf9a8d4, 0xbbf7d0, 0xfde68a, 0xc4b5fd]);
        },
        summer() {
            sunflower(-9.5, -D / 2 + 2); sunflower(-8.3, -D / 2 + 2.4); sunflower(9.5, -D / 2 + 2); sunflower(8.3, -D / 2 + 2.4);
            umbrella(21.5, D / 2 - 3.6);
            for (const [x, c] of [[-10.5, 0xf97316], [10.5, 0x22d3ee]]) { // ly nước ép
                add(cyl(0.12, 0.09, 0.32, new THREE.MeshStandardMaterial({ color: c, transparent: true, opacity: 0.85, roughness: 0.1 })), x, 0.16, D / 2 - 1.3);
            }
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, [0xfacc15, 0x22d3ee, 0xf97316, 0xffffff]);
        },
        autumn() {
            const fall = [0xea580c, 0xdc2626, 0xca8a04, 0xf59e0b, 0x9a3412];
            crownTree(-9.2, -D / 2 + 2.1, { colors: fall, pot: 0x78350f, potBand: null, size: 0.17, count: 220 });
            crownTree(9.2, -D / 2 + 2.1, { colors: fall, pot: 0x78350f, potBand: null, size: 0.17, count: 220 });
            const leafMat = fall.map((c) => mat(c, { roughness: 0.9 }));
            for (let i = 0; i < 70; i++) { // lá rụng trên sàn
                const x = (rnd(i) - 0.5) * (W - 4), z = (rnd(i * 3) - 0.5) * (D - 4);
                if (Math.abs(x) > 9.5 && Math.abs(x) < 22) continue; // tránh khu bàn làm việc
                const l = add(mesh(new THREE.CircleGeometry(0.12, 5), leafMat[i % leafMat.length], 0, 0, 0, false), x, 0.04, z);
                l.rotation.set(-Math.PI / 2, 0, rnd(i * 7) * 6);
            }
            bunting(-W / 2 + 1, W / 2 - 1, -D / 2 + 0.7, 6.3, fall);
        },
        winter() {
            const frost = [0xffffff, 0xe0f2fe, 0xbae6fd];
            crownTree(-9.2, -D / 2 + 2.1, { colors: frost, trunk: 0x44403c, pot: 0x334155, potBand: 0x94a3b8, count: 200 });
            crownTree(9.2, -D / 2 + 2.1, { colors: frost, trunk: 0x44403c, pot: 0x334155, potBand: 0x94a3b8, count: 200 });
            for (const x of [-10.5, 10.5]) { // cốc ca cao nóng bốc khói
                add(cyl(0.14, 0.12, 0.3, mat(0xdc2626)), x, 0.15, D / 2 - 1.3);
                const steam = add(mesh(new THREE.SphereGeometry(0.1, 8, 6), new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.5 }), 0, 0, 0, false), x, 0.45, D / 2 - 1.3);
                anim.push((dt, t) => { const k = (t * 0.6 + x) % 1; steam.position.y = 0.35 + k * 0.6; steam.material.opacity = 0.5 * (1 - k); steam.scale.setScalar(1 + k); });
            }
            stringLights(5.95, [0xfde68a, 0xffffff]);
        },
    };

    // ===== Pháo hoa (Tết, năm mới, lễ lớn) =====
    const fx = new THREE.Group();
    const bursts = [];
    let nextBurst = 1;
    if (look.fireworks) {
        const tex = particleTexture('spark');
        for (let i = 0; i < 5; i++) {
            const n = 140, geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.BufferAttribute(new Float32Array(n * 3), 3));
            const m = new THREE.PointsMaterial({ size: 0.7, map: tex, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, toneMapped: false });
            const p = new THREE.Points(geo, m);
            p.visible = false;
            fx.add(p);
            bursts.push({ p, vel: new Float32Array(n * 3), life: 0, n });
        }
    }
    function spawnBurst() {
        const b = bursts.find((x) => x.life <= 0);
        if (!b) return;
        const cx = (Math.random() - 0.5) * W * 0.8, cy = 7 + Math.random() * 2.5, cz = -D / 2 + 3 + Math.random() * D * 0.45;
        const pos = b.p.geometry.attributes.position.array;
        for (let i = 0; i < b.n; i++) {
            const u = Math.random() * 2 - 1, a = Math.random() * Math.PI * 2, s = 3 + Math.random() * 2, r = Math.sqrt(1 - u * u);
            pos.set([cx, cy, cz], i * 3);
            b.vel.set([Math.cos(a) * r * s, u * s, Math.sin(a) * r * s], i * 3);
        }
        b.p.material.color.setHex(look.fireworks[Math.floor(Math.random() * look.fireworks.length)]);
        b.p.material.opacity = 1;
        b.p.visible = true;
        b.life = 1.6;
        b.p.geometry.attributes.position.needsUpdate = true;
    }

    return {
        key,
        look,
        /** Bỏ 2 chậu cây cạnh Strategy Hub vì theme đặt cây/đồ trang trí lớn ở đó. */
        replacesBackPlants: true,
        /** Câu chào trên biển neon chính + dòng phụ. */
        signs: {
            tagline: theme?.greeting ?? 'CREATIVE  AI  STUDIO',
            sub: key === 'tet' ? `XUÂN ${(theme.can_chi ?? '').toUpperCase()} ${theme.year ?? ''}` : null,
            logo: look.logo,
            tag: look.tag,
        },
        /** Gọi mỗi lần dựng lại phòng (room đã được clear). */
        decorate(roomGroup, depth, width) {
            room = roomGroup; D = depth; W = width; anim = [];
            (DECOR[key] ?? DECOR.winter)();
        },
        attach(scene) { if (bursts.length) scene.add(fx); },
        update(dt, t, reduced) {
            if (reduced) return;
            for (const f of anim) f(dt, t);
            if (!bursts.length) return;
            nextBurst -= dt;
            if (nextBurst <= 0) { spawnBurst(); nextBurst = 0.4 + Math.random() * 0.9; }
            for (const b of bursts) {
                if (b.life <= 0) continue;
                b.life -= dt;
                const pos = b.p.geometry.attributes.position.array;
                for (let i = 0; i < b.n; i++) {
                    b.vel[i * 3 + 1] -= 2.2 * dt;
                    pos[i * 3] += b.vel[i * 3] * dt; pos[i * 3 + 1] += b.vel[i * 3 + 1] * dt; pos[i * 3 + 2] += b.vel[i * 3 + 2] * dt;
                }
                b.p.geometry.attributes.position.needsUpdate = true;
                b.p.material.opacity = Math.max(0, b.life / 1.6);
                if (b.life <= 0) b.p.visible = false;
            }
        },
    };
}
