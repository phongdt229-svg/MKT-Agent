// Dãy phòng tiện ích phía trước văn phòng 3D: Phòng họp · Phòng ăn · Gym · Phòng chiếu phim.
// Nhân viên / Agent đang rảnh đi qua cửa vào phòng: ngồi họp, ăn uống, chạy bộ, tập tạ, giãn cơ, xem phim.
import * as THREE from 'three';

export const AMENITY_DEPTH = 12; // chiều sâu dãy phòng (m), nối tiếp mép trước văn phòng

const ROOMS = [
    { key: 'meeting', name: 'Phòng họp', icon: '🤝', color: '#60a5fa', floor: 0xc7d2fe },
    { key: 'canteen', name: 'Phòng ăn', icon: '🍜', color: '#fb923c', floor: 0xfef3c7 },
    { key: 'gym', name: 'Gym', icon: '🏋️', color: '#22c55e', floor: 0x334155 },
    { key: 'cinema', name: 'Phòng chiếu phim', icon: '🍿', color: '#ec4899', floor: 0x4c0519 },
];

/** Hướng mặt nhân vật (rotation.y) khi nhìn theo vector (dx, dz) — mô hình mặc định nhìn về −z. */
const face = (dx, dz) => Math.atan2(dx, dz) + Math.PI;

/**
 * Dựng dãy phòng vào group `room`. h = helpers của office.js: { mat, glow, mesh, box, cyl, canvasTexture, floorShape, label }.
 * Trả về { spots, update } — spots: chỗ ngồi/tập cho nhân viên rảnh, kèm đường đi qua cửa (via).
 */
export function buildAmenities(room, D, W, h) {
    const { mat, glow, mesh, box, cyl, canvasTexture, floorShape, label } = h;
    const z0 = D / 2, z1 = D / 2 + AMENITY_DEPTH, zc = (z0 + z1) / 2;
    const rw = W / ROOMS.length; // bề rộng mỗi phòng
    const cxOf = (i) => -W / 2 + rw * (i + 0.5);
    const spots = [];
    const anim = [];
    const add = (o, x = 0, y = 0, z = 0) => { o.position.set(x, y, z); room.add(o); return o; };
    const glass = new THREE.MeshStandardMaterial({ color: 0xbae6fd, transparent: true, opacity: 0.16, roughness: 0.05, metalness: 0.3, depthWrite: false });
    const frame = mat(0xf8fafc);
    const post = mat(0x334155);

    // Đường đi: từ văn phòng ra trước cửa → qua cửa → chỗ ngồi
    const viaFor = (cx) => [{ x: cx, z: z0 - 1.2 }, { x: cx, z: z0 + 1.2 }];
    const spot = (i, play, x, z, faceAngle, extra = {}) => spots.push({ x, z, face: faceAngle, play, exact: true, via: viaFor(cxOf(i)), ...extra });

    // ---------- Sàn, tường, vách kính, cửa ----------
    add(box(W, 0.04, AMENITY_DEPTH, mat(0xe7e5e4, { roughness: 0.8 })), 0, -0.01, zc);
    const partition = (len, x, z, alongX) => { // vách: chân tường trắng + kính + khung
        const [w, d] = alongX ? [len, 0.12] : [0.12, len];
        add(box(w, 0.8, d, frame), x, 0.4, z);
        add(box(alongX ? len : 0.08, 2.2, alongX ? 0.08 : len, glass), x, 1.9, z).castShadow = false;
        add(box(alongX ? len : 0.14, 0.1, alongX ? 0.14 : len, post), x, 3.05, z);
    };
    ROOMS.forEach((r, i) => {
        const cx = cxOf(i), x0 = cx - rw / 2, x1 = cx + rw / 2;
        room.add(floorShape(rw - 0.6, AMENITY_DEPTH - 0.6, 0.5, r.floor, cx, zc, 0.02));
        // vách sau (giáp văn phòng) có cửa rộng 2,4 m ở giữa
        const door = 1.2;
        partition(cx - door - x0, (x0 + cx - door) / 2, z0, true);
        partition(x1 - cx - door, (cx + door + x1) / 2, z0, true);
        for (const s of [-1, 1]) add(box(0.14, 3.1, 0.14, post), cx + s * door, 1.55, z0);
        // vách ngăn giữa các phòng
        if (i > 0) partition(AMENITY_DEPTH, x0, zc, false);
        // nhãn tên phòng (HTML, luôn dễ đọc) treo trên cửa
        const tag = label(`<span class="ic">${r.icon}</span>${r.name}`, 'o-room');
        tag.element.style.setProperty('--rc', r.color);
        add(tag, cx, 3.4, z0 + 0.2);
    });
    // tường kính hai bên + lan can thấp phía trước
    for (const side of [-1, 1]) {
        add(box(0.3, 0.8, AMENITY_DEPTH, frame), side * W / 2, 0.4, zc);
        add(box(0.1, 4.9, AMENITY_DEPTH, glass), side * W / 2, 3.25, zc).castShadow = false;
        for (let z = z0 + 3; z < z1; z += 4) add(box(0.2, 4.9, 0.2, post), side * W / 2, 3.25, z);
    }
    add(box(W, 0.5, 0.15, frame), 0, 0.25, z1);
    add(box(W, 0.6, 0.06, glass), 0, 0.8, z1).castShadow = false;

    // Ghế: mặt ghế cao 0,55 (khớp SIT_Y của nhân vật), lưng ghế phía sau người ngồi
    function chair(x, z, faceAngle, color, arm = false) {
        const g = new THREE.Group();
        const m = mat(color, { roughness: 0.5 });
        g.add(box(0.55, 0.1, 0.55, m, 0, 0.5, 0));
        g.add(box(0.55, 0.7, 0.08, m, 0, 0.9, 0.3));
        if (arm) for (const s of [-1, 1]) g.add(box(0.08, 0.25, 0.5, m, s * 0.3, 0.65, 0.02));
        g.add(cyl(0.03, 0.03, 0.45, mat(0x475569), 0, 0.23, 0, 6));
        g.rotation.y = faceAngle;
        return add(g, x, 0, z);
    }
    const plant = (x, z) => {
        add(cyl(0.3, 0.24, 0.55, mat(0xf8fafc)), x, 0.28, z);
        add(mesh(new THREE.IcosahedronGeometry(0.55, 0), mat(0x16a34a, { flatShading: true })), x, 1.05, z);
    };

    // ===================== PHÒNG HỌP =====================
    {
        const i = 0, cx = cxOf(i), tz = zc + 0.6;
        add(box(2.0, 0.08, 5.6, mat(0xf1f5f9, { roughness: 0.3 })), cx, 0.76, tz);
        for (const [dx, dz] of [[-0.7, -2.3], [0.7, -2.3], [-0.7, 2.3], [0.7, 2.3]]) add(cyl(0.05, 0.05, 0.74, mat(0x475569), 0, 0, 0, 8), cx + dx, 0.37, tz + dz);
        [-1.95, -0.65, 0.65, 1.95].forEach((dz) => {
            for (const s of [-1, 1]) { // ghế hai bên bàn nhìn vào nhau
                const x = cx + s * 1.45, z = tz + dz, f = face(-s, 0);
                chair(x, z, f, 0x1e3a8a);
                spot(i, 'meet', x, z, f, { via: [...viaFor(cx), { x: cx + s * 2.4, z: z0 + 2.0 }] }); // vòng qua màn chiếu
                add(box(0.32, 0.01, 0.22, mat(0xffffff)), cx + s * 0.6, 0.805, z); // giấy tờ
            }
        });
        // màn hình trình chiếu ở đầu bàn, quay về camera
        const slide = canvasTexture(512, 288, (c, w, hh) => {
            c.fillStyle = '#0f172a'; c.fillRect(0, 0, w, hh);
            c.fillStyle = '#e2e8f0'; c.font = 'bold 34px "Segoe UI", system-ui, sans-serif'; c.fillText('Q4 MARKETING REVIEW', 28, 52);
            [90, 140, 120, 190, 230].forEach((v, k) => { c.fillStyle = ['#60a5fa', '#a78bfa', '#f472b6', '#34d399', '#fbbf24'][k]; c.fillRect(40 + k * 90, hh - 30 - v, 56, v); });
            c.strokeStyle = '#f8fafc'; c.lineWidth = 4; c.beginPath(); c.moveTo(60, 200); c.lineTo(160, 170); c.lineTo(250, 180); c.lineTo(340, 110); c.lineTo(440, 70); c.stroke();
        });
        add(box(3.6, 2.1, 0.12, mat(0x111827)), cx, 1.95, tz - 3.6);
        add(new THREE.Mesh(new THREE.PlaneGeometry(3.4, 1.9), new THREE.MeshBasicMaterial({ map: slide.tex, toneMapped: false })), cx, 1.95, tz - 3.53);
        add(box(0.12, 0.9, 0.12, post), cx, 0.45, tz - 3.6);
        // bảng trắng + cây
        add(box(0.08, 1.4, 2.6, mat(0xffffff)), cx - rw / 2 + 0.35, 1.6, tz + 0.5);
        for (let k = 0; k < 6; k++) add(box(0.02, 0.28, 0.28, mat([0xfef08a, 0xfbcfe8, 0xbfdbfe][k % 3])), cx - rw / 2 + 0.41, 1.85 - Math.floor(k / 3) * 0.4, tz - 0.3 + (k % 3) * 0.55);
        plant(cx + rw / 2 - 0.9, z1 - 0.9); plant(cx - rw / 2 + 0.9, z1 - 0.9);
    }

    // ===================== PHÒNG ĂN =====================
    {
        const i = 1, cx = cxOf(i);
        // quầy bếp dọc vách trái: máy pha cà phê, lò vi sóng, giỏ trái cây, tủ lạnh
        const kx = cx - rw / 2 + 0.75;
        add(box(1.1, 0.95, 5.2, mat(0xffffff, { roughness: 0.4 })), kx, 0.48, z0 + 3.8);
        add(box(1.15, 0.06, 5.25, mat(0x78716c, { roughness: 0.3 })), kx, 0.98, z0 + 3.8);
        add(box(0.45, 0.55, 0.4, mat(0x111827, { metalness: 0.5 })), kx, 1.28, z0 + 2);
        add(mesh(new THREE.SphereGeometry(0.05, 8, 6), glow(0x22c55e, 2), 0, 0, 0, false), kx + 0.23, 1.4, z0 + 2);
        add(box(0.6, 0.38, 0.45, mat(0xe5e7eb, { metalness: 0.4 })), kx, 1.2, z0 + 3.2);
        add(cyl(0.3, 0.2, 0.15, mat(0x92400e), 0, 0, 0, 16), kx, 1.08, z0 + 4.4);
        [0xef4444, 0xfacc15, 0x84cc16, 0xf97316].forEach((c, k) => add(mesh(new THREE.SphereGeometry(0.09, 10, 8), mat(c)), kx + Math.cos(k * 1.6) * 0.12, 1.2, z0 + 4.4 + Math.sin(k * 1.6) * 0.12));
        add(box(1.0, 2.0, 0.9, mat(0xe2e8f0, { metalness: 0.5, roughness: 0.25 })), kx, 1.0, z0 + 7.3);
        add(box(0.04, 0.6, 0.04, mat(0x64748b)), kx + 0.52, 1.35, z0 + 7.0);
        // bàn tròn + 4 ghế
        const table = (tx, tz) => {
            add(cyl(0.85, 0.85, 0.06, mat(0xfafaf9, { roughness: 0.3 }), 0, 0, 0, 28), tx, 0.76, tz);
            add(cyl(0.06, 0.25, 0.74, mat(0x334155), 0, 0, 0, 10), tx, 0.37, tz);
            for (let k = 0; k < 4; k++) {
                const a = k * Math.PI / 2 + Math.PI / 4, x = tx + Math.cos(a) * 1.15, z = tz + Math.sin(a) * 1.15;
                const f = face(tx - x, tz - z);
                chair(x, z, f, [0xf97316, 0xfacc15, 0x14b8a6, 0xef4444][k]);
                spot(i, 'eat', x, z, f);
                const px = tx + Math.cos(a) * 0.5, pz = tz + Math.sin(a) * 0.5; // đĩa + bát + ly
                add(cyl(0.17, 0.15, 0.02, mat(0xffffff), 0, 0, 0, 18), px, 0.8, pz);
                add(mesh(new THREE.SphereGeometry(0.1, 10, 6, 0, Math.PI * 2, 0, Math.PI / 2), mat([0xfde68a, 0x86efac, 0xfca5a5, 0xfed7aa][k])), px, 0.82, pz);
                add(cyl(0.05, 0.04, 0.14, new THREE.MeshStandardMaterial({ color: 0x92400e, roughness: 0.2 }), 0, 0, 0, 10), tx + Math.cos(a + 0.5) * 0.45, 0.86, tz + Math.sin(a + 0.5) * 0.45);
            }
        };
        table(cx + 0.9, z0 + 3.4);
        table(cx + 2.4, z0 + 8.6);
        table(cx - 1.6, z0 + 8.9);
        // đèn thả trên bàn
        for (const [x, z] of [[cx + 0.9, z0 + 3.4], [cx + 2.4, z0 + 8.6], [cx - 1.6, z0 + 8.9]]) {
            add(cyl(0.012, 0.012, 1.6, mat(0x111827), 0, 0, 0, 5), x, 4.2, z);
            add(cyl(0.12, 0.38, 0.3, mat(0xf97316, { side: THREE.DoubleSide }), 0, 0, 0, 16), x, 3.3, z);
            add(mesh(new THREE.SphereGeometry(0.1, 10, 8), glow(0xfde68a, 3), 0, 0, 0, false), x, 3.18, z);
        }
    }

    // ===================== GYM =====================
    {
        const i = 2, cx = cxOf(i);
        for (let k = 0; k < 5; k++) add(box(rw - 1, 0.005, 0.05, mat(0x475569)), cx, 0.03, z0 + 2 + k * 2); // vạch sàn cao su
        // 2 máy chạy bộ, người chạy quay mặt ra phía camera
        const belts = [];
        for (const dx of [-3.6, -1.6]) {
            const x = cx + dx, z = z0 + 3.2;
            add(box(0.9, 0.2, 2.0, mat(0x1f2937)), x, 0.1, z);
            const belt = add(box(0.7, 0.02, 1.8, mat(0x111827, { roughness: 0.9 })), x, 0.21, z);
            belts.push(belt);
            for (const s of [-1, 1]) add(box(0.06, 1.1, 0.06, mat(0x94a3b8, { metalness: 0.6 })), x + s * 0.42, 0.75, z + 0.85);
            add(box(0.9, 0.08, 0.3, mat(0x94a3b8, { metalness: 0.6 })), x, 1.3, z + 0.9);
            const scr = add(box(0.5, 0.3, 0.05, glow(0x22d3ee, 1.4)), x, 1.45, z + 0.98);
            scr.rotation.x = -0.4;
            spot(i, 'run', x, z - 0.1, face(0, 1));
        }
        // ghế đẩy tạ + thanh tạ
        const bx = cx + 2.2, bz = z0 + 3.4;
        add(box(0.5, 0.1, 1.6, mat(0x111827)), bx, 0.5, bz);
        add(box(0.4, 0.45, 0.4, mat(0x475569)), bx, 0.22, bz);
        for (const s of [-1, 1]) add(box(0.06, 1.3, 0.06, mat(0x94a3b8, { metalness: 0.7 })), bx + s * 0.6, 0.65, bz - 0.6);
        const bar = add(cyl(0.025, 0.025, 2.0, mat(0xd1d5db, { metalness: 0.8 }), 0, 0, 0, 8), bx, 1.25, bz - 0.6);
        bar.rotation.z = Math.PI / 2;
        for (const s of [-1, 1]) {
            const plate = add(cyl(0.28, 0.28, 0.08, mat(0x111827), 0, 0, 0, 20), bx + s * 0.85, 1.25, bz - 0.6);
            plate.rotation.z = Math.PI / 2;
        }
        // giá tạ tay dọc vách phải: người tập đứng trước giá
        const rx = cx + rw / 2 - 0.6;
        add(box(0.5, 0.9, 3.2, mat(0x1f2937)), rx, 0.45, z0 + 7.2);
        for (let k = 0; k < 6; k++) {
            const d = add(cyl(0.07, 0.07, 0.36, mat([0xef4444, 0x3b82f6, 0x22c55e][k % 3]), 0, 0, 0, 10), rx, 0.97, z0 + 5.9 + k * 0.52);
            d.rotation.x = Math.PI / 2;
        }
        const aroundBench = [...viaFor(cx), { x: cx + 0.8, z: z0 + 5.2 }];
        spot(i, 'lift', rx - 1.1, z0 + 6.4, face(1, 0), { via: aroundBench });
        spot(i, 'lift', rx - 1.1, z0 + 8.0, face(1, 0), { via: aroundBench });
        // thảm yoga
        [[cx - 3.4, 0x8b5cf6], [cx - 1.4, 0x14b8a6]].forEach(([x, c]) => {
            add(box(0.8, 0.02, 1.9, mat(c, { roughness: 0.9 })), x, 0.03, z0 + 8.4);
            spot(i, 'stretch', x, z0 + 8.4, face(0, 1));
        });
        // bao cát treo trên giá
        const sx = cx + 1.2, sz = z0 + 9.6;
        for (const s of [-1, 1]) add(box(0.08, 2.8, 0.08, post), sx + s * 0.8, 1.4, sz);
        add(box(1.7, 0.08, 0.08, post), sx, 2.8, sz);
        const bag = new THREE.Group();
        bag.add(cyl(0.008, 0.008, 0.5, mat(0x111827), 0, -0.25, 0, 4));
        bag.add(cyl(0.25, 0.25, 1.1, mat(0xb91c1c, { roughness: 0.7 }), 0, -1.05, 0, 16));
        add(bag, sx, 2.78, sz);
        // gương
        add(box(0.05, 1.8, 3.4, new THREE.MeshStandardMaterial({ color: 0xe0f2fe, metalness: 0.9, roughness: 0.05 })), cx - rw / 2 + 0.12, 1.9, z0 + 4.2);
        anim.push((dt, t) => {
            bag.rotation.x = Math.sin(t * 1.6) * 0.12; bag.rotation.z = Math.sin(t * 1.1) * 0.06;
            belts.forEach((b) => { b.material.color.setHSL(0, 0, 0.06 + (Math.sin(t * 20) * 0.5 + 0.5) * 0.04); });
        });
    }

    // ===================== PHÒNG CHIẾU PHIM =====================
    {
        const i = 3, cx = cxOf(i);
        const sxw = W / 2 - 0.5; // màn hình trên tường kính bên phải, ghế quay về màn hình (+x)
        const movie = canvasTexture(384, 216, () => {});
        let frameT = 0;
        const drawMovie = (t) => {
            const c = movie.ctx, w = 384, hh = 216;
            const g = c.createLinearGradient(0, 0, 0, hh);
            g.addColorStop(0, `hsl(${(t * 20) % 360}, 70%, 35%)`); g.addColorStop(1, `hsl(${(t * 20 + 80) % 360}, 70%, 18%)`);
            c.fillStyle = g; c.fillRect(0, 0, w, hh);
            c.fillStyle = 'rgba(255,255,255,.85)'; c.beginPath(); c.arc(80 + ((t * 40) % (w + 80)) - 40, 70, 26, 0, Math.PI * 2); c.fill();
            c.fillStyle = '#0f172a';
            for (let k = 0; k < 6; k++) { const hx = ((k * 90 - t * 60) % (w + 120) + w + 120) % (w + 120) - 60; c.fillRect(hx, hh - 40 - (k % 3) * 25, 50, 60 + (k % 3) * 25); }
            c.fillStyle = '#fff'; c.font = 'bold 22px "Segoe UI", system-ui, sans-serif'; c.fillText('MKT-AGENT FILMS', 14, 28);
            movie.tex.needsUpdate = true;
        };
        drawMovie(0);
        const sz = zc + 0.3;
        add(box(0.15, 3.0, 6.6, mat(0x111827)), sxw, 2.1, sz);
        const screen = add(new THREE.Mesh(new THREE.PlaneGeometry(6.3, 2.8), new THREE.MeshBasicMaterial({ map: movie.tex, toneMapped: false })), sxw - 0.09, 2.1, sz);
        screen.rotation.y = -Math.PI / 2;
        // máy chiếu + chùm sáng
        const px = cx - rw / 2 + 0.6;
        add(box(0.5, 0.3, 0.4, mat(0x111827)), px, 3.2, sz);
        const beamLen = sxw - px;
        const beam = add(mesh(new THREE.ConeGeometry(1.6, beamLen, 20, 1, true), new THREE.MeshBasicMaterial({ color: 0xfef3c7, transparent: true, opacity: 0.07, depthWrite: false, side: THREE.DoubleSide, blending: THREE.AdditiveBlending }), 0, 0, 0, false), px + beamLen / 2, 2.65, sz);
        beam.rotation.z = Math.PI / 2;
        // 3 hàng ghế nhung đỏ
        [cx + 1.6, cx - 0.4, cx - 2.4].forEach((x, row) => {
            if (row > 0) add(box(1.6, 0.18 * row, 6, mat(0x3f0a14)), x - 0.2, 0.09 * row, sz); // bậc
            for (let k = 0; k < 4; k++) {
                const z = sz - 2.1 + k * 1.4, y0 = 0.18 * row;
                const f = face(1, 0);
                const ch = chair(x, z, f, 0xb91c1c, true);
                ch.position.y = y0;
                spot(i, 'movie', x, z, f, { y: y0, via: [...viaFor(cx), { x: x + 0.75, z: z0 + 2.8 }, { x: x + 0.75, z }] }); // đi theo lối trước hàng ghế
                if ((k + row) % 2 === 0) { // hộp bỏng ngô
                    add(cyl(0.09, 0.07, 0.2, mat(0xef4444), 0, 0, 0, 10), x + 0.05, y0 + 0.75, z + 0.42);
                    add(mesh(new THREE.SphereGeometry(0.09, 8, 6), mat(0xfef9c3)), x + 0.05, y0 + 0.87, z + 0.42);
                }
            }
        });
        // đèn LED dọc lối đi
        for (let k = 0; k < 6; k++) add(mesh(new THREE.SphereGeometry(0.05, 8, 6), glow(0xf472b6, 2.4), 0, 0, 0, false), cx - 4 + k * 1.6, 0.06, z1 - 0.8);
        anim.push((dt, t) => { frameT += dt; if (frameT > 0.08) { frameT = 0; drawMovie(t); } beam.material.opacity = 0.06 + Math.sin(t * 7) * 0.015; });
    }

    return {
        spots,
        update(dt, t) { for (const f of anim) f(dt, t); },
    };
}
