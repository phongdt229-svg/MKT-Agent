// Văn phòng AI 3D — "Creative AI Studio": agency marketing với Creative Lab (AI Agent),
// trường quay (Phòng sản xuất video), Strategy Hub (AI Manager) và Team Hub (nhân sự).
// Mọi trạng thái lấy từ dữ liệu thật (/office/state), cập nhật mỗi 5 giây.
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/OrbitControls.js';
import { CSS2DRenderer, CSS2DObject } from 'three/addons/CSS2DRenderer.js';
import { buildPerson, setLegs, setArms, STAND_Y, SIT_Y } from './office-person.js?v=5';
import { seasonLook, createSeason, particleTexture } from './office-season.js?v=4';
import { buildAmenities, AMENITY_DEPTH } from './office-amenities.js?v=2';

const root = document.getElementById('office');
const canvasHost = document.getElementById('office-canvas');
const labelHost = document.getElementById('office-labels');
const msgEl = document.getElementById('office-msg');
const hudEl = document.getElementById('office-hud');
const panelEl = document.getElementById('office-panel');
const tableEl = document.getElementById('office-table');
const STATE_URL = root.dataset.stateUrl;
const LABELS = JSON.parse(root.dataset.labels);
const POLL_MS = 5000;
const THEME = JSON.parse(root.dataset.theme || '{}'); // giao diện theo ngày lễ / mùa (server chọn)
const LOOK = seasonLook(THEME);
const REDUCED_MOTION = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const STATUS_COLORS = {
    working: 0x22c55e, thinking: 0xa855f7, reviewing: 0xf59e0b,
    blocked: 0xef4444, idle: 0x94a3b8, offline: 0x475569,
};
// Bảng màu thương hiệu "agency": coral, vàng, xanh ngọc, xanh dương, tím, hồng
const BRAND = [0xff6b6b, 0xfeca57, 0x1dd1a1, 0x54a0ff, 0xa55eea, 0xff9ff3, 0x48dbfb, 0xff9f43];
const SKIN = [0xf1c27d, 0xe0ac69, 0xc68642, 0xffdbac, 0x8d5524];
const HAIR = [0x1f2937, 0x3f2a1d, 0x111827, 0x6b4423, 0x7c2d12, 0xa16207];

const css = (hex) => '#' + hex.toString(16).padStart(6, '0');
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const hash = (s) => [...s].reduce((h, c) => (h * 31 + c.charCodeAt(0)) >>> 0, 7);
const initials = (name) => name.split(/\s+/).filter(Boolean).slice(-2).map((w) => w[0]).join('').toUpperCase();

// ---------- Renderer / scene ----------
let renderer;
try {
    renderer = new THREE.WebGLRenderer({ antialias: true });
} catch (e) {
    msgEl.textContent = 'Trình duyệt không hỗ trợ WebGL nên không hiển thị được 3D. Xem dạng danh sách bên dưới.';
}

const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(42, 1, 0.1, 300);
const labelRenderer = new CSS2DRenderer({ element: labelHost });
let controls;

if (renderer) {
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.05;
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    canvasHost.appendChild(renderer.domElement);

    controls = new OrbitControls(camera, renderer.domElement);
    controls.target.set(0, 1, 0);
    controls.enableDamping = true;
    controls.maxPolarAngle = Math.PI / 2.1;
    controls.minDistance = 7;
    controls.maxDistance = 95;
}

// ---------- Texture vẽ bằng canvas (không cần file ảnh) ----------
function canvasTexture(w, h, draw) {
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    draw(ctx, w, h);
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.anisotropy = 4;
    return { tex, canvas, ctx };
}
function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
}

// Bầu trời phía sau: dải màu theo ngày lễ / mùa
scene.background = canvasTexture(16, 512, (c, w, h) => {
    const g = c.createLinearGradient(0, 0, 0, h);
    LOOK.sky.forEach((color, i) => g.addColorStop([0, 0.45, 0.75, 1][i], color));
    c.fillStyle = g;
    c.fillRect(0, 0, w, h);
}).tex;
scene.fog = new THREE.Fog(LOOK.fog, 70, 140);
root.style.background = `linear-gradient(180deg, ${LOOK.sky[0]}, ${LOOK.sky[1]} 45%, ${LOOK.sky[2]} 80%, ${LOOK.sky[3]})`;

// ---------- Ánh sáng ----------
scene.add(new THREE.HemisphereLight(LOOK.hemi[0], LOOK.hemi[1], 1.25));
const sun = new THREE.DirectionalLight(0xfff1e0, 2.4);
sun.position.set(16, 26, 14);
sun.castShadow = true;
sun.shadow.mapSize.set(2048, 2048);
sun.shadow.bias = -0.0004;
Object.assign(sun.shadow.camera, { left: -32, right: 32, top: 32, bottom: -32 });
scene.add(sun);
const accentLights = [
    [LOOK.accents[0], -16, 6, -4], // Creative Lab
    [LOOK.accents[1], 16, 6, -4],  // Team Hub
    [LOOK.accents[2], 0, 7, -6],   // Strategy Hub
];
for (const [color, x, y, z] of accentLights) {
    const l = new THREE.PointLight(color, 40, 26, 1.6);
    l.position.set(x, y, z);
    scene.add(l);
}

// ---------- Helpers dựng hình ----------
const mat = (color, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.6, metalness: 0.05, ...extra });
const glow = (color, intensity = 1.5) => new THREE.MeshStandardMaterial({ color: 0x111111, emissive: color, emissiveIntensity: intensity });
function mesh(geo, material, x = 0, y = 0, z = 0, shadow = true) {
    const m = new THREE.Mesh(geo, material);
    m.position.set(x, y, z);
    m.castShadow = shadow;
    m.receiveShadow = true;
    return m;
}
const box = (w, h, d, material, x, y, z) => mesh(new THREE.BoxGeometry(w, h, d), material, x, y, z);
const cyl = (rt, rb, h, material, x, y, z, seg = 24) => mesh(new THREE.CylinderGeometry(rt, rb, h, seg), material, x, y, z);
function plane(w, h, material, x, y, z, ry = 0) {
    const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), material);
    m.position.set(x, y, z);
    m.rotation.y = ry;
    m.receiveShadow = true;
    return m;
}
function label(html, className) {
    const el = document.createElement('div');
    el.className = className;
    el.innerHTML = html;
    return new CSS2DObject(el);
}
function floorShape(w, d, r, color, x, z, y = 0.015) {
    const s = new THREE.Shape();
    s.moveTo(-w / 2 + r, -d / 2);
    s.lineTo(w / 2 - r, -d / 2); s.quadraticCurveTo(w / 2, -d / 2, w / 2, -d / 2 + r);
    s.lineTo(w / 2, d / 2 - r); s.quadraticCurveTo(w / 2, d / 2, w / 2 - r, d / 2);
    s.lineTo(-w / 2 + r, d / 2); s.quadraticCurveTo(-w / 2, d / 2, -w / 2, d / 2 - r);
    s.lineTo(-w / 2, -d / 2 + r); s.quadraticCurveTo(-w / 2, -d / 2, -w / 2 + r, -d / 2);
    const m = new THREE.Mesh(new THREE.ShapeGeometry(s), mat(color, { roughness: 0.95 }));
    m.rotation.x = -Math.PI / 2;
    m.position.set(x, y, z);
    m.receiveShadow = true;
    return m;
}

// Biển neon (chữ phát sáng vẽ bằng canvas)
function neonSign(text, color, width, height, font = 'bold 120px "Segoe UI", system-ui, sans-serif') {
    const { tex } = canvasTexture(1024, 256, (c, w, h) => {
        c.font = font;
        c.textAlign = 'center';
        c.textBaseline = 'middle';
        c.shadowColor = color;
        for (const blur of [40, 20, 8]) {
            c.shadowBlur = blur;
            c.fillStyle = color;
            c.fillText(text, w / 2, h / 2);
        }
        c.shadowBlur = 0;
        c.fillStyle = '#ffffff';
        c.fillText(text, w / 2, h / 2);
    });
    return new THREE.Mesh(new THREE.PlaneGeometry(width, height), new THREE.MeshBasicMaterial({ map: tex, transparent: true, toneMapped: false, depthWrite: false }));
}

// Đồ trang trí theo ngày lễ / mùa
const season = createSeason(THEME, { mat, glow, mesh, box, cyl, neonSign, canvasTexture });
season.attach(scene);

// Poster chiến dịch trên tường
const POSTERS = [
    ['TẾT 2027', 'Chiến dịch mùa lễ', ['#ff6b6b', '#feca57']],
    ['SALE 50%', 'Flash sale cuối tuần', ['#a55eea', '#ff9ff3']],
    ['#VIRAL', 'Nội dung chạm cảm xúc', ['#1dd1a1', '#48dbfb']],
    ['NEW APP', 'Ra mắt sản phẩm', ['#54a0ff', '#5f27cd']],
    ['CONTENT ✦ AI', 'Sáng tạo không giới hạn', ['#ff9f43', '#ee5253']],
];
// Poster đầu tiên đổi theo dịp lễ / mùa hiện tại
if (THEME.name) POSTERS[0] = [THEME.name, THEME.kind === 'event' ? 'Chiến dịch mùa lễ' : 'Chiến dịch theo mùa', [LOOK.sky[2], LOOK.sky[1]]];
function poster([title, sub, [c1, c2]]) {
    const { tex } = canvasTexture(384, 512, (c, w, h) => {
        const g = c.createLinearGradient(0, 0, w, h);
        g.addColorStop(0, c1);
        g.addColorStop(1, c2);
        c.fillStyle = g;
        c.fillRect(0, 0, w, h);
        c.fillStyle = 'rgba(255,255,255,.18)';
        c.beginPath(); c.arc(w * 0.78, h * 0.22, 90, 0, Math.PI * 2); c.fill();
        c.beginPath(); c.arc(w * 0.15, h * 0.85, 60, 0, Math.PI * 2); c.fill();
        c.fillStyle = '#fff';
        c.font = 'bold 64px "Segoe UI", system-ui, sans-serif';
        c.textAlign = 'center';
        c.fillText(title, w / 2, h * 0.55, w - 30);
        c.font = '26px "Segoe UI", system-ui, sans-serif';
        c.fillText(sub, w / 2, h * 0.66, w - 30);
        c.font = 'bold 20px "Segoe UI", system-ui, sans-serif';
        c.fillText('MKT-AGENT', w / 2, h - 28);
    });
    const g = new THREE.Group();
    g.add(box(1.75, 2.3, 0.06, mat(0xffffff), 0, 0, -0.03));
    const face = new THREE.Mesh(new THREE.PlaneGeometry(1.6, 2.13), new THREE.MeshStandardMaterial({ map: tex, roughness: 0.5 }));
    face.position.z = 0.005;
    g.add(face);
    return g;
}

// Màn hình máy tính: giao diện "app" vẽ sẵn, màu phát sáng đổi theo trạng thái
const screenTex = canvasTexture(256, 160, (c, w, h) => {
    c.fillStyle = '#f8fafc'; c.fillRect(0, 0, w, h);
    c.fillStyle = '#cbd5e1'; c.fillRect(0, 0, w, 18);
    c.fillStyle = '#e2e8f0'; c.fillRect(0, 18, 48, h);
    for (let i = 0; i < 5; i++) { c.fillStyle = '#94a3b8'; c.fillRect(8, 30 + i * 22, 32, 8); }
    const bars = [60, 95, 40, 120, 80, 105];
    bars.forEach((v, i) => { c.fillStyle = ['#ff6b6b', '#feca57', '#1dd1a1', '#54a0ff', '#a55eea', '#ff9ff3'][i]; c.fillRect(64 + i * 30, h - 14 - v, 20, v); });
}).tex;

// ---------- Phòng ----------
const room = new THREE.Group();
scene.add(room);
let roomKey = '';
const REC_DEPTH = 16; // chiều sâu dải giải trí ở phía trước
let gameSpots = []; // điểm chơi/đi dạo của nhân viên rảnh (toạ độ thế giới)
let amenities = null; // dãy phòng tiện ích (họp, ăn, gym, phim)
const W = 52;

function buildRoom(D, studio) {
    const key = D + ':' + studio.join(',');
    if (key === roomKey) return;
    roomKey = key;
    room.clear();

    // Sàn gỗ sáng
    const wood = canvasTexture(512, 512, (c, w, h) => {
        c.fillStyle = '#e7d3b5'; c.fillRect(0, 0, w, h);
        for (let y = 0; y < h; y += 32) {
            const off = (y / 32) % 2 ? 128 : 0;
            for (let x = -off; x < w; x += 256) {
                c.fillStyle = `hsl(33, 38%, ${78 + ((x + y) % 7) - 3}%)`;
                c.fillRect(x + 1, y + 1, 254, 30);
            }
        }
    }).tex;
    wood.wrapS = wood.wrapT = THREE.RepeatWrapping;
    wood.repeat.set(W / 8, D / 8);
    const floor = new THREE.Mesh(new THREE.PlaneGeometry(W, D), new THREE.MeshStandardMaterial({ map: wood, roughness: 0.55 }));
    floor.rotation.x = -Math.PI / 2;
    floor.receiveShadow = true;
    room.add(floor);

    // Thảm phân khu (bo góc, màu pastel)
    room.add(floorShape(17, D - REC_DEPTH - 8, 1.2, 0xe9d5ff, -15.5, -D / 2 + 3 + (D - REC_DEPTH - 8) / 2));   // Creative Lab
    room.add(floorShape(17, D - REC_DEPTH - 8, 1.2, 0xccfbf1, 15.5, -D / 2 + 3 + (D - REC_DEPTH - 8) / 2));    // Team Hub
    room.add(floorShape(10, 9, 4.4, 0x312e81, 0, -D / 2 + 7.5)); // Strategy Hub

    // Tường: tường sau trắng có dải màu thương hiệu, tường bên là kính
    const wallMat = mat(0xf8fafc);
    room.add(box(W, 6, 0.3, wallMat, 0, 3, -D / 2));
    BRAND.slice(0, 5).forEach((color, i) => room.add(box(W / 5, 0.35, 0.05, mat(color), -W / 2 + W / 10 + (i * W) / 5, 0.6, -D / 2 + 0.18)));
    for (const side of [-1, 1]) {
        room.add(box(0.3, 0.8, D, wallMat, side * W / 2, 0.4, 0));
        room.add(box(0.3, 0.3, D, wallMat, side * W / 2, 5.85, 0));
        const glass = new THREE.Mesh(new THREE.BoxGeometry(0.1, 4.9, D), new THREE.MeshStandardMaterial({ color: 0xbae6fd, transparent: true, opacity: 0.18, roughness: 0.05, metalness: 0.3 }));
        glass.position.set(side * W / 2, 3.25, 0);
        room.add(glass);
        for (let z = -D / 2 + 4; z < D / 2; z += 5) room.add(box(0.2, 4.9, 0.2, mat(0x334155), side * W / 2, 3.25, z));
    }

    // Biển neon thương hiệu + tên khu
    const logo = neonSign('MKT-AGENT', season.signs.logo, 11, 2.75);
    logo.position.set(0, 4.35, -D / 2 + 0.2);
    room.add(logo);
    const tagline = neonSign(season.signs.tagline, season.signs.tag, 11, 1.65, 'bold 84px "Segoe UI", system-ui, sans-serif');
    tagline.position.set(0, 2.85, -D / 2 + 0.2);
    room.add(tagline);
    if (season.signs.sub) {
        const sub = neonSign(season.signs.sub, season.signs.logo, 8, 1.2, 'bold 84px "Segoe UI", system-ui, sans-serif');
        sub.position.set(0, 1.85, -D / 2 + 0.2);
        room.add(sub);
    }
    const zoneSign = (text, color, x) => {
        const s = neonSign(text, color, 9, 1.8, 'bold 110px "Segoe UI", system-ui, sans-serif');
        s.position.set(x, 4.95, -D / 2 + 0.2);
        room.add(s);
    };
    zoneSign('CREATIVE LAB', '#f472b6', -15.5);
    zoneSign('TEAM HUB', '#5eead4', 15.5);

    // Poster chiến dịch (trái) và mood board với giấy nhớ (phải)
    POSTERS.forEach((p, i) => {
        const g = poster(p);
        g.position.set(-20 + i * 2.1, 2.3, -D / 2 + 0.2);
        g.rotation.z = (i % 2 ? 1 : -1) * 0.03;
        room.add(g);
    });
    const board = box(8.5, 3.3, 0.08, mat(0xfefce8), 15.5, 2.35, -D / 2 + 0.2);
    room.add(board);
    for (let i = 0; i < 24; i++) {
        const note = box(0.72, 0.72, 0.02, mat([0xfef08a, 0xfbcfe8, 0xbfdbfe, 0xbbf7d0, 0xfed7aa][i % 5]), 12 + (i % 8) * 1, 3.5 - Math.floor(i / 8) * 1.05, -D / 2 + 0.26);
        note.rotation.z = ((i * 37) % 11 - 5) * 0.02;
        room.add(note);
    }

    // Đèn thả trần phía trên các khu
    const lampShade = mat(0xfef3c7, { metalness: 0.6, roughness: 0.3, side: THREE.DoubleSide });
    for (const [x, z] of [[-20, -6], [-15.5, -6], [-11, -6], [11, -6], [15.5, -6], [20, -6], [-20, 2], [-11, 2], [11, 2], [20, 2]]) {
        if (z > D / 2 - 3) continue;
        room.add(cyl(0.015, 0.015, 2.2, mat(0x111827), x, 6.9, z, 6));
        room.add(cyl(0.1, 0.42, 0.36, lampShade, x, 5.7, z));
        const bulb = mesh(new THREE.SphereGeometry(0.13, 16, 12), glow(0xfde68a, 3), x, 5.5, z, false);
        room.add(bulb);
    }

    // Cây xanh & ghế lười (bean bag) cho không khí sáng tạo
    const plant = (x, z, s = 1) => {
        const g = new THREE.Group();
        g.add(cyl(0.38, 0.3, 0.7, mat(0xf97316), 0, 0.35, 0));
        for (let i = 0; i < 5; i++) {
            const leaf = mesh(new THREE.ConeGeometry(0.28, 1.3, 6), mat(0x16a34a, { flatShading: true }), Math.cos(i * 1.26) * 0.18, 1.25, Math.sin(i * 1.26) * 0.18);
            leaf.rotation.set(Math.sin(i * 1.26) * 0.45, 0, -Math.cos(i * 1.26) * 0.45);
            g.add(leaf);
        }
        g.position.set(x, 0, z);
        g.scale.setScalar(s);
        room.add(g);
    };
    plant(-W / 2 + 1.5, -D / 2 + 1.5, 1.3); plant(W / 2 - 1.5, -D / 2 + 1.5, 1.3);
    plant(-W / 2 + 1.5, D / 2 - 1.5); plant(W / 2 - 1.5, D / 2 - 1.5);
    if (!season.replacesBackPlants) { plant(-7, -D / 2 + 1.4); plant(7, -D / 2 + 1.4); }
    const beanBag = (x, z, color) => {
        const b = mesh(new THREE.SphereGeometry(0.75, 20, 14), mat(color, { roughness: 0.9 }), x, 0.45, z);
        b.scale.set(1, 0.62, 1);
        room.add(b);
    };
    // ===== Khu giải trí rộng ở phía trước: nhân viên rảnh ra đây chơi =====
    const rz0 = D / 2 - REC_DEPTH, zc = rz0 + REC_DEPTH / 2 + 0.3;
    room.add(floorShape(W - 6, REC_DEPTH - 2.2, 1.2, 0x3b3a6e, 0, zc, 0.02));
    room.add(floorShape(W - 7.4, REC_DEPTH - 3.6, 1.0, 0x4c4a8a, 0, zc, 0.025));
    const gsign = neonSign('GAME ZONE • CHILL & PLAY', '#22d3ee', 10, 1.3, 'bold 62px "Segoe UI", system-ui, sans-serif');
    gsign.position.set(0, 4.6, rz0 + 0.7);
    room.add(gsign);
    for (const x of [-4.5, 4.5]) room.add(cyl(0.012, 0.012, 1.6, mat(0x111827), x, 5.4, rz0 + 0.7, 6));
    const fc = (x, z, tx, tz) => Math.atan2(-(tx - x), -(tz - z)); // góc quay để nhìn về (tx,tz); mặc định nhìn -z
    const spots = [];
    const spot = (x, z, tx, tz, play) => spots.push({ x, z, face: fc(x, z, tx, tz), play });
    const legsOf = (g, pts, h, color) => pts.forEach(([lx, lz]) => g.add(cyl(0.05, 0.05, h, mat(color), lx, h / 2, lz, 8)));

    // Bóng bàn
    const pp = new THREE.Group();
    pp.add(box(2.7, 0.08, 1.5, mat(0x1d4ed8, { roughness: 0.4 }), 0, 0.78, 0));
    pp.add(box(0.03, 0.14, 1.5, mat(0xf8fafc), 0, 0.88, 0)); // lưới
    pp.add(box(2.7, 0.01, 0.03, mat(0xf8fafc), 0, 0.825, 0));
    legsOf(pp, [[-1.2, -0.6], [1.2, -0.6], [-1.2, 0.6], [1.2, 0.6]], 0.76, 0x334155);
    pp.position.set(-20, 0, zc);
    room.add(pp);
    spot(-20, zc + 1.35, -20, zc, 'pingpong'); spot(-20, zc - 1.35, -20, zc, 'pingpong');

    // Bóng đá bàn
    const fb = new THREE.Group();
    fb.add(box(1.6, 0.2, 0.9, mat(0x7c4a21), 0, 0.82, 0));
    fb.add(box(1.4, 0.02, 0.7, mat(0x16a34a), 0, 0.93, 0));
    legsOf(fb, [[-0.7, -0.38], [0.7, -0.38], [-0.7, 0.38], [0.7, 0.38]], 0.72, 0x1f2937);
    [-0.45, -0.15, 0.15, 0.45].forEach((rx, i) => {
        const rod = cyl(0.014, 0.014, 1.3, mat(0xcbd5e1), rx, 1.0, 0, 8);
        rod.rotation.x = Math.PI / 2;
        fb.add(rod);
        for (const pz of [-0.18, 0.18]) fb.add(box(0.07, 0.16, 0.05, mat(i % 2 ? 0xef4444 : 0x3b82f6), rx, 1.0, pz));
        fb.add(cyl(0.025, 0.025, 0.12, mat(0x111827), rx, 1.0, 0.68, 8).rotateX(Math.PI / 2));
    });
    fb.position.set(-12.5, 0, zc);
    room.add(fb);
    spot(-12.5, zc + 1.0, -12.5, zc, 'foosball'); spot(-12.5, zc - 1.0, -12.5, zc, 'foosball');

    // Bi-a
    const pool = new THREE.Group();
    pool.add(box(3.0, 0.14, 1.7, mat(0x5b3a1e, { roughness: 0.5 }), 0, 0.84, 0));
    pool.add(box(2.7, 0.02, 1.4, mat(0x15803d, { roughness: 0.95 }), 0, 0.92, 0));
    for (const [rw, rd, rx, rz] of [[3.0, 0.14, 0, -0.78], [3.0, 0.14, 0, 0.78], [0.14, 1.7, -1.43, 0], [0.14, 1.7, 1.43, 0]]) pool.add(box(rw, 0.1, rd, mat(0x7c4a21), rx, 0.97, rz));
    legsOf(pool, [[-1.3, -0.65], [1.3, -0.65], [-1.3, 0.65], [1.3, 0.65]], 0.78, 0x3b2a1e);
    [0xef4444, 0xfacc15, 0x3b82f6, 0xf97316, 0x8b5cf6, 0x111827, 0xf8fafc].forEach((c, i) => pool.add(mesh(new THREE.SphereGeometry(0.052, 12, 10), mat(c, { roughness: 0.2 }), 0.2 + (i % 3) * 0.11, 0.97, -0.22 + Math.floor(i / 3) * 0.12)));
    pool.position.set(-3, 0, zc - 1);
    room.add(pool);
    spot(-4.2, zc - 1 + 1.3, -4.2, zc - 1, 'pool'); spot(-1.8, zc - 1 - 1.3, -1.8, zc - 1, 'pool');

    // Dãy máy arcade
    [[-9.2, 0x7c3aed, 0x22d3ee], [-7.9, 0xdb2777, 0xfacc15], [-6.6, 0x0891b2, 0xf472b6], [-5.3, 0x65a30d, 0x60a5fa]].forEach(([ax, body, scr]) => {
        const ar = new THREE.Group();
        ar.add(box(0.9, 1.9, 0.8, mat(body), 0, 0.95, 0));
        ar.add(box(0.7, 0.5, 0.05, glow(scr, 1.6), 0, 1.45, 0.41));
        ar.add(box(0.8, 0.1, 0.5, mat(0x1e1b4b), 0, 0.95, 0.5));
        ar.add(mesh(new THREE.SphereGeometry(0.06, 10, 8), glow(0xef4444, 2), -0.15, 1.03, 0.6, false));
        ar.add(mesh(new THREE.SphereGeometry(0.06, 10, 8), glow(0xfacc15, 2), 0.15, 1.03, 0.6, false));
        ar.position.set(ax, 0, rz0 + 1.9);
        room.add(ar);
        spot(ax, rz0 + 1.9 + 1.1, ax, rz0 + 1.9, 'arcade');
    });

    // Phi tiêu (tường trái)
    const dart = new THREE.Group();
    [[0.4, 0x111827], [0.32, 0xf8fafc], [0.24, 0x16a34a], [0.16, 0xef4444], [0.06, 0x111827]].forEach(([r, c], i) => dart.add(cyl(r, r, 0.04 + i * 0.006, mat(c), 0, 0, 0, 28)));
    dart.rotation.z = Math.PI / 2;
    dart.position.set(-W / 2 + 0.3, 1.7, zc + 5);
    room.add(dart);
    room.add(box(0.05, 0.012, 1.4, mat(0xfacc15), -W / 2 + 3.6, 0.04, zc + 5));
    spot(-W / 2 + 3.9, zc + 4.3, -W / 2 + 0.3, zc + 5, 'dart'); spot(-W / 2 + 3.9, zc + 5.8, -W / 2 + 0.3, zc + 5, 'dart');

    // Ném rổ (tường phải)
    const hoop = new THREE.Group();
    hoop.add(box(0.08, 1.1, 1.6, mat(0xf8fafc, { transparent: true, opacity: 0.85 }), 0, 0, 0));
    hoop.add(box(0.09, 0.45, 0.6, mat(0xef4444), 0, -0.1, 0));
    const rim = new THREE.Mesh(new THREE.TorusGeometry(0.27, 0.025, 8, 24), mat(0xf97316));
    rim.rotation.x = Math.PI / 2;
    rim.position.set(-0.4, -0.3, 0);
    hoop.add(rim);
    const net = new THREE.Mesh(new THREE.CylinderGeometry(0.27, 0.15, 0.3, 12, 1, true), new THREE.MeshStandardMaterial({ color: 0xf8fafc, wireframe: true }));
    net.position.set(-0.4, -0.46, 0);
    hoop.add(net);
    hoop.position.set(W / 2 - 0.5, 3.5, zc - 4);
    room.add(hoop);
    const court = new THREE.Mesh(new THREE.RingGeometry(1.9, 2.0, 40, 1, 0, Math.PI), mat(0xfacc15));
    court.rotation.x = -Math.PI / 2; court.rotation.z = Math.PI / 2;
    court.position.set(W / 2 - 2.5, 0.04, zc - 4);
    room.add(court);
    spot(W / 2 - 5, zc - 4, W / 2 - 0.9, zc - 4, 'shoot'); spot(W / 2 - 5, zc - 2.4, W / 2 - 0.9, zc - 4, 'shoot');

    // Phòng console: TV + sofa
    const tv = new THREE.Group();
    tv.add(box(3.4, 1.9, 0.12, mat(0x0f172a), 0, 1.7, 0));
    tv.add(box(3.2, 1.7, 0.02, glow(0x3b82f6, 1.3), 0, 1.7, 0.07));
    tv.add(box(2.4, 0.5, 0.5, mat(0x1f2937), 0, 0.25, 0.1));
    tv.position.set(12, 0, zc - 0.8);
    room.add(tv);
    const sofa = new THREE.Group();
    sofa.add(box(4.2, 0.45, 1.2, mat(0x7c3aed), 0, 0.25, 0));
    sofa.add(box(4.2, 0.85, 0.28, mat(0x6d28d9), 0, 0.7, 0.55));
    for (const sx of [-2.05, 2.05]) sofa.add(box(0.28, 0.7, 1.2, mat(0x6d28d9), sx, 0.45, 0));
    sofa.position.set(12, 0, zc + 3.4);
    room.add(sofa);
    room.add(box(1.6, 0.35, 0.8, mat(0xf8fafc), 12, 0.18, zc + 1.7));
    [10.8, 12, 13.2].forEach((sx) => spot(sx, zc + 3.5, sx, zc - 0.8, 'sofa'));

    // Cờ vua
    const chess = new THREE.Group();
    chess.add(cyl(0.07, 0.07, 0.7, mat(0x334155), 0, 0.35, 0, 10));
    chess.add(cyl(0.65, 0.65, 0.05, mat(0xf1f5f9), 0, 0.72, 0, 28));
    const { tex: chessTex } = canvasTexture(256, 256, (c, w, h) => {
        for (let i = 0; i < 8; i++) for (let j = 0; j < 8; j++) { c.fillStyle = (i + j) % 2 ? '#78350f' : '#fde68a'; c.fillRect(i * w / 8, j * h / 8, w / 8, h / 8); }
    });
    const bd = new THREE.Mesh(new THREE.PlaneGeometry(0.8, 0.8), new THREE.MeshStandardMaterial({ map: chessTex }));
    bd.rotation.x = -Math.PI / 2; bd.position.y = 0.752;
    chess.add(bd);
    for (const [px, pz, c] of [[-0.2, -0.2, 0x111827], [0.2, 0.2, 0xf8fafc], [0.0, -0.2, 0x111827], [-0.2, 0.2, 0xf8fafc]]) chess.add(cyl(0.04, 0.05, 0.12, mat(c), px, 0.82, pz, 10));
    for (const sx of [-1.05, 1.05]) { chess.add(cyl(0.25, 0.25, 0.46, mat(sx < 0 ? 0xf59e0b : 0x14b8a6), sx, 0.23, 0, 16)); }
    chess.position.set(4, 0, zc + 4.2);
    room.add(chess);
    spot(2.95, zc + 4.2, 4, zc + 4.2, 'chess'); spot(5.05, zc + 4.2, 4, zc + 4.2, 'chess');

    // Quầy cà phê
    const bar = new THREE.Group();
    bar.add(box(5, 1.05, 0.8, mat(0x5b3a1e), 0, 0.52, 0));
    bar.add(box(5.3, 0.07, 1.05, mat(0xf8fafc), 0, 1.08, 0));
    bar.add(box(0.7, 0.5, 0.5, mat(0xcbd5e1, { metalness: 0.7, roughness: 0.3 }), -1.4, 1.37, 0));
    bar.add(mesh(new THREE.SphereGeometry(0.05, 8, 8), glow(0x22c55e, 2), -1.4, 1.5, 0.26, false));
    for (const cx of [0, 0.5, 1.0, 1.6]) bar.add(cyl(0.07, 0.055, 0.14, mat(BRAND[Math.floor(cx * 4 + 1) % BRAND.length]), cx, 1.19, 0.1, 12));
    bar.position.set(20, 0, rz0 + 1.9);
    room.add(bar);
    const csign = neonSign('COFFEE', '#fbbf24', 3, 0.7, 'bold 100px "Segoe UI", system-ui, sans-serif');
    csign.position.set(20, 2.9, rz0 + 1.55);
    room.add(csign);
    spot(18.8, rz0 + 3.2, 18.8, rz0 + 1.9, 'coffee'); spot(21.2, rz0 + 3.2, 21.2, rz0 + 1.9, 'coffee');

    // Ghế lười thư giãn
    beanBag(21.5, zc + 4.4, 0xff6b6b); beanBag(19.6, zc + 5.4, 0xfeca57); beanBag(23, zc + 5.6, 0x54a0ff);
    spot(21.5, zc + 4.4, 21.5, zc, 'chill'); spot(19.6, zc + 5.4, 19.6, zc, 'chill'); spot(23, zc + 5.6, 23, zc, 'chill');
    // điểm đi dạo
    for (const [sx, sz] of [[-15, zc + 5.5], [-1, zc + 5.5], [8, zc - 4], [-16, zc - 4.5], [0, 0], [-8, 2], [8, 2]]) spots.push({ x: sx, z: sz, face: 0, play: 'stroll' });
    gameSpots = spots;

    // Trường quay (Phòng sản xuất video) ở phía trước, chính giữa
    if (studio.length) {
        const zs = D / 2 - 6.5 - REC_DEPTH;
        const sw = Math.max(10, studio.length * 4.6 + 2);
        room.add(floorShape(sw + 2, 8.5, 0.6, 0x1f2937, 0, zs + 0.2, 0.02));
        // khung băng dính vàng
        for (const [w, d, x, z] of [[sw + 1.6, 0.12, 0, zs - 3.9], [sw + 1.6, 0.12, 0, zs + 4.3], [0.12, 8.2, -(sw + 1.6) / 2, zs + 0.2], [0.12, 8.2, (sw + 1.6) / 2, zs + 0.2]]) {
            room.add(box(w, 0.01, d, mat(0xfacc15), x, 0.035, z));
        }
        // phông xanh (green screen) cong
        const screenMat = mat(0x22c55e, { roughness: 0.95 });
        room.add(box(sw, 3.6, 0.1, screenMat, 0, 1.8, zs - 3.4));
        const cove = mesh(new THREE.CylinderGeometry(0.8, 0.8, sw, 16, 1, true, 0, Math.PI / 2), screenMat, 0, 0.8, zs - 2.6);
        cove.rotation.set(0, 0, Math.PI / 2);
        cove.rotation.y = Math.PI;
        room.add(cove);
        // đèn softbox hai bên
        for (const side of [-1, 1]) {
            const x = side * (sw / 2 + 0.2);
            room.add(cyl(0.04, 0.04, 2.6, mat(0x111827), x, 1.3, zs - 1.2, 8));
            const soft = box(1.2, 0.9, 0.5, glow(0xfff7ed, 2.2), x, 2.7, zs - 1.2);
            soft.rotation.y = -side * 0.6;
            room.add(soft);
            const sl = new THREE.SpotLight(0xfff7ed, 60, 14, 0.7, 0.6);
            sl.position.set(x, 2.8, zs - 1.2);
            sl.target.position.set(0, 0.8, zs);
            room.add(sl, sl.target);
        }
        // máy quay trên chân máy
        const cam = new THREE.Group();
        for (let i = 0; i < 3; i++) {
            const leg = cyl(0.03, 0.03, 1.7, mat(0x111827), Math.cos(i * 2.1) * 0.35, 0.8, Math.sin(i * 2.1) * 0.35, 6);
            leg.rotation.set(Math.sin(i * 2.1) * 0.25, 0, -Math.cos(i * 2.1) * 0.25);
            cam.add(leg);
        }
        cam.add(box(0.45, 0.4, 0.8, mat(0x0f172a, { metalness: 0.5, roughness: 0.3 }), 0, 1.75, 0));
        const lens = cyl(0.14, 0.18, 0.35, mat(0x1e293b, { metalness: 0.7 }), 0, 1.75, -0.55);
        lens.rotation.x = Math.PI / 2;
        cam.add(lens);
        cam.add(mesh(new THREE.SphereGeometry(0.05, 10, 8), glow(0xef4444, 3), 0.17, 1.98, 0.1, false));
        cam.position.set(-sw / 2 + 1, 0, zs + 3.2);
        cam.rotation.y = 0.5;
        room.add(cam);
        // bảng clapperboard
        const clap = new THREE.Group();
        clap.add(box(0.6, 0.45, 0.04, mat(0x111827), 0, 0.3, 0));
        for (let i = 0; i < 4; i++) clap.add(box(0.15, 0.08, 0.045, mat(i % 2 ? 0xffffff : 0x111827), -0.225 + i * 0.15, 0.57, 0));
        clap.position.set(sw / 2 - 1, 0.03, zs + 3.4);
        clap.rotation.set(-Math.PI / 2 + 0.25, 0, 0.4);
        room.add(clap);
        const sign = neonSign('STUDIO  •  ON AIR', '#fb7185', 8, 1.5, 'bold 100px "Segoe UI", system-ui, sans-serif');
        sign.position.set(0, 3.95, zs - 3.3);
        room.add(sign);
    }

    // Dãy phòng tiện ích phía trước: Phòng họp · Phòng ăn · Gym · Phòng chiếu phim
    amenities = buildAmenities(room, D, W, { mat, glow, mesh, box, cyl, canvasTexture, floorShape, label });
    gameSpots.push(...amenities.spots);

    // Trang trí theo ngày lễ / mùa
    season.decorate(room, D, W);
}

// ---------- Strategy Hub: bảng hologram số liệu thật ----------
const kpi = canvasTexture(512, 320, () => {});
function drawKpi(s) {
    const c = kpi.ctx, w = 512, h = 320;
    c.clearRect(0, 0, w, h);
    roundRect(c, 4, 4, w - 8, h - 8, 26);
    c.fillStyle = 'rgba(30, 27, 75, 0.72)'; c.fill();
    c.strokeStyle = '#c4b5fd'; c.lineWidth = 4; c.stroke();
    c.fillStyle = '#e9d5ff'; c.font = 'bold 30px "Segoe UI", system-ui, sans-serif'; c.textAlign = 'left';
    c.fillText('📊 CAMPAIGN PULSE', 28, 52);
    const items = [
        ['Nhiệm vụ mở', s.open_tasks, '#67e8f9'], ['Chờ duyệt', s.pending_approvals, '#fcd34d'],
        ['Video sản xuất', s.videos_in_production ?? 0, '#f9a8d4'], ['AI đang chạy', s.running_runs, '#86efac'],
    ];
    items.forEach(([k, v, color], i) => {
        const x = 28 + (i % 2) * 240, y = 120 + Math.floor(i / 2) * 105;
        c.fillStyle = color; c.font = 'bold 62px "Segoe UI", system-ui, sans-serif'; c.fillText(String(v ?? 0), x, y);
        c.fillStyle = '#ddd6fe'; c.font = '24px "Segoe UI", system-ui, sans-serif'; c.fillText(k, x, y + 32);
    });
    kpi.tex.needsUpdate = true;
}
drawKpi({});

// ---------- Hạt bay theo mùa (cánh hoa, tuyết, lá, confetti, tim, đom đóm…) ----------
const sparkCount = LOOK.particles.count ?? 160;
const FALLING = LOOK.particles.dir === 'down';
const sparkGeo = new THREE.BufferGeometry();
const sparkPos = new Float32Array(sparkCount * 3);
const sparkCol = new Float32Array(sparkCount * 3);
const sparkSpeed = [];
for (let i = 0; i < sparkCount; i++) {
    sparkPos.set([(Math.random() - 0.5) * W * 0.95, Math.random() * 6, (Math.random() - 0.5) * 30], i * 3);
    const c = new THREE.Color(LOOK.particles.colors[i % LOOK.particles.colors.length]);
    sparkCol.set([c.r, c.g, c.b], i * 3);
    sparkSpeed.push(FALLING ? 0.35 + Math.random() * 0.5 : 0.15 + Math.random() * 0.35);
}
sparkGeo.setAttribute('position', new THREE.BufferAttribute(sparkPos, 3));
sparkGeo.setAttribute('color', new THREE.BufferAttribute(sparkCol, 3));
const sparkKind = LOOK.particles.kind;
const sparks = new THREE.Points(sparkGeo, new THREE.PointsMaterial({
    size: { spark: 0.36, ember: 0.34, snow: 0.4, petal: 0.42, leaf: 0.5, heart: 0.55, confetti: 0.36 }[sparkKind] ?? 0.4,
    map: particleTexture(sparkKind), vertexColors: true, transparent: true, opacity: 0.9, alphaTest: 0.05, toneMapped: false, depthWrite: false,
}));
scene.add(sparks);

// ---------- Nhân vật & bàn làm việc ----------
const members = new Map(); // key -> {data, group, parts}
const clickables = [];

function createWorkstation(m) {
    const g = new THREE.Group();
    const h = hash(m.key);
    const isAgent = m.kind === 'agent';
    const accent = BRAND[h % BRAND.length];

    // Bàn trắng viền màu thương hiệu
    g.add(box(2.3, 0.08, 1.15, mat(0xffffff, { roughness: 0.35 }), 0, 0.76, 0));
    g.add(box(2.3, 0.06, 0.04, mat(accent), 0, 0.73, 0.58));
    for (const x of [-1.05, 1.05]) g.add(box(0.06, 0.74, 1.0, mat(0xe2e8f0), x, 0.37, 0));

    // Màn hình
    g.add(box(0.1, 0.3, 0.1, mat(0xcbd5e1), 0, 0.95, -0.3));
    g.add(box(1.15, 0.72, 0.05, mat(0x0f172a, { metalness: 0.3 }), 0, 1.33, -0.33));
    const screenMat = new THREE.MeshStandardMaterial({ map: screenTex, emissiveMap: screenTex, emissive: 0x22c55e, emissiveIntensity: 0.8, roughness: 0.3 });
    const screen = new THREE.Mesh(new THREE.PlaneGeometry(1.05, 0.62), screenMat);
    screen.position.set(0, 1.33, -0.302);
    g.add(screen);
    g.add(box(0.7, 0.03, 0.22, mat(0xe5e7eb), 0, 0.815, 0.1)); // bàn phím
    // đồ trên bàn: cốc cà phê màu, sổ phác thảo, cây nhỏ
    g.add(cyl(0.07, 0.06, 0.16, mat(BRAND[(h >> 3) % BRAND.length]), 0.88, 0.88, -0.05, 12));
    const sketch = box(0.36, 0.02, 0.26, mat(0xfef3c7), -0.78, 0.81, 0.12);
    sketch.rotation.y = 0.25;
    g.add(sketch);
    if (h % 3 === 0) {
        g.add(cyl(0.08, 0.06, 0.12, mat(0xf97316), -0.85, 0.86, -0.3, 10));
        g.add(mesh(new THREE.IcosahedronGeometry(0.13, 0), mat(0x22c55e, { flatShading: true }), -0.85, 1.0, -0.3));
    }

    // Ghế công thái học màu
    const chairMat = mat(accent, { roughness: 0.5 });
    g.add(box(0.66, 0.1, 0.62, chairMat, 0, 0.5, 0.95));
    g.add(box(0.62, 0.78, 0.08, chairMat, 0, 0.95, 1.26));
    g.add(cyl(0.035, 0.035, 0.42, mat(0x64748b), 0, 0.25, 0.95, 8));
    g.add(cyl(0.3, 0.3, 0.04, mat(0x334155), 0, 0.04, 0.95, 5));

    // Nhân vật tỉ lệ người thật (xem office-person.js)
    // Giới tính suy từ tên (đệm "Thị" → nữ, "Văn" → nam), không có thì theo mã băm ổn định
    const female = !isAgent && (/\sThị\s/i.test(' ' + m.name + ' ') ? true : /\sVăn\s/i.test(' ' + m.name + ' ') ? false : ((h >> 5) & 1) === 1);
    const person = buildPerson(THREE, { female, isAgent, h, accent, skinHex: SKIN[h % SKIN.length], hairHex: HAIR[(h >> 1) % HAIR.length] });
    const { avatar, body, head, arms, legs, bodyMat, headMat, visorMat, extraMats } = person;
    avatar.position.set(0, SIT_Y, 0.95);
    setLegs(person, 'sit');
    setArms(person, 'rest');
    g.add(avatar);

    // Vòng trạng thái dưới chân & vòng "đang suy nghĩ"
    const ringMat = new THREE.MeshBasicMaterial({ color: accent, transparent: true, opacity: 0.85, toneMapped: false });
    const floorRing = new THREE.Mesh(new THREE.RingGeometry(0.72, 0.86, 40), ringMat);
    floorRing.rotation.x = -Math.PI / 2;
    floorRing.position.set(0, 0.03, 0.95);
    g.add(floorRing);
    const ring = new THREE.Mesh(new THREE.TorusGeometry(0.42, 0.025, 8, 40), new THREE.MeshBasicMaterial({ color: 0xd8b4fe, toneMapped: false }));
    ring.position.set(0, 1.85, 0.95);
    ring.rotation.x = Math.PI / 2;
    ring.visible = false;
    g.add(ring);
    // bóng đèn ý tưởng khi đang làm việc
    const bulb = mesh(new THREE.SphereGeometry(0.11, 14, 12), glow(0xfde047, 2.5), 0, 2.05, 0.95, false);
    bulb.visible = false;
    g.add(bulb);

    // Nhãn tên gọn (trạng thái hiện khi rê chuột)
    const tag = label('', 'o-label' + (m.is_manager ? ' o-manager' : '') + (isAgent ? ' is-agent' : ''));
    tag.position.set(0, 2.45, 0.95);
    tag.element.addEventListener('click', () => openPanel(m.key));
    g.add(tag);
    const bubble = label('', 'o-bubble');
    bubble.position.set(0, 3.05, 0.95);
    bubble.element.hidden = true;
    g.add(bubble);

    const parts = { accent, avatar, head, arms, legs, body, screenMat, ringMat, floorRing, ring, bulb, tag, bubble, bodyMat, headMat, visorMat, extraMats, phase: (h % 100) / 10 };
    parts.origColors = [bodyMat, headMat].map((mm) => mm.color.getHex());

    // AI Manager: bục tròn, vòng sáng, hologram và bảng số liệu
    if (m.is_manager) {
        g.scale.setScalar(1.25);
        g.add(cyl(2.4, 2.6, 0.18, mat(0x1e1b4b, { metalness: 0.5, roughness: 0.3 }), 0, 0.02, 0.4, 64));
        const halo = new THREE.Mesh(new THREE.TorusGeometry(2.5, 0.05, 8, 80), new THREE.MeshBasicMaterial({ color: 0xa78bfa, toneMapped: false }));
        halo.rotation.x = Math.PI / 2;
        halo.position.set(0, 0.13, 0.4);
        g.add(halo);
        const holo = new THREE.Mesh(new THREE.IcosahedronGeometry(0.5, 1), new THREE.MeshStandardMaterial({ color: 0xc4b5fd, emissive: 0x7c3aed, emissiveIntensity: 0.9, wireframe: true }));
        holo.position.set(-1.7, 2.1, -0.1);
        g.add(holo);
        const board = new THREE.Mesh(new THREE.PlaneGeometry(2.9, 1.8), new THREE.MeshBasicMaterial({ map: kpi.tex, transparent: true, toneMapped: false, side: THREE.DoubleSide, depthWrite: false }));
        board.position.set(1.6, 2.6, -0.6);
        board.rotation.y = -0.25;
        g.add(board);
        parts.holo = holo;
        parts.halo = halo;
        parts.board = board;
    }

    g.traverse((o) => { if (o.isMesh) { o.userData.memberKey = m.key; clickables.push(o); } });
    return { group: g, parts };
}

function applyMember(entry, m) {
    entry.data = m;
    const p = entry.parts;
    const color = STATUS_COLORS[m.status] ?? STATUS_COLORS.idle;
    const offline = m.status === 'offline';
    p.ringMat.color.setHex(offline ? 0x475569 : p.accent); // vòng dưới chân: màu riêng từng người (trạng thái xem ở nhãn tên/màn hình)
    p.ringMat.opacity = offline ? 0.25 : 0.85;
    p.ring.visible = m.status === 'thinking';
    p.bulb.visible = m.status === 'working';
    p.screenMat.emissive.setHex(offline ? 0x000000 : color);
    p.screenMat.emissiveIntensity = offline ? 0 : (m.status === 'idle' ? 0.25 : 0.8);
    p.screenMat.color.setHex(offline ? 0x1e293b : 0xffffff);
    [p.bodyMat, p.headMat].forEach((mm, i) => mm.color.setHex(offline ? 0x64748b : p.origColors[i]));
    if (p.visorMat) { p.visorMat.emissive.setHex(offline ? 0x000000 : color); }
    p.extraMats.forEach((mm) => { mm.emissiveIntensity = offline ? 0 : 2; });

    const avatar = m.kind === 'agent' ? (m.is_manager ? '👑' : '🤖') : esc(initials(m.name));
    p.tag.element.style.setProperty('--st', css(color));
    p.tag.element.innerHTML = `<span class="av">${avatar}</span><span class="nm">${esc(m.name)}</span><small>${esc(LABELS[m.status] ?? m.status)}${m.activity ? ' · ' + esc(m.activity) : ''}</small>`;
    p.tag.element.setAttribute('title', `${m.name} — ${LABELS[m.status] ?? m.status}${m.activity ? '\n' + m.activity : ''}`);
}

// ---------- Bố cục ----------
let currentDepth = 30;
function layout(list) {
    const manager = list.find((m) => m.is_manager);
    const studio = list.filter((m) => m.kind === 'agent' && !m.is_manager && m.zone === 'studio');
    const lab = list.filter((m) => m.kind === 'agent' && !m.is_manager && m.zone !== 'studio');
    const people = list.filter((m) => m.kind === 'user');
    const cols = 3, dx = 5.4, dz = 5.2;
    const rows = Math.max(Math.ceil(lab.length / cols), Math.ceil(people.length / cols), 2);
    const depth = Math.max(30, rows * dz + 12 + (studio.length ? 0 : -4)) + REC_DEPTH;
    currentDepth = depth;
    buildRoom(depth, studio.map((m) => m.key));
    const z0 = -depth / 2 + 5.5;

    const pos = new Map();
    const place = (arr, cx) => arr.forEach((m, i) => {
        const c = i % cols, r = Math.floor(i / cols);
        const v = new THREE.Vector3(cx + (c - 1) * dx, 0, z0 + r * dz);
        v.stagger = c === 1 ? 1 : 0; // cột giữa đặt nhãn cao hơn để không chồng với 2 bên
        pos.set(m.key, v);
    });
    place(lab, -15.5);
    place(people, 15.5);
    if (manager) pos.set(manager.key, new THREE.Vector3(0, 0, -depth / 2 + 7));
    const zs = depth / 2 - 6.5 - REC_DEPTH;
    studio.forEach((m, i) => { const v = new THREE.Vector3((i - (studio.length - 1) / 2) * 4.6, 0, zs); v.stagger = i % 2; pos.set(m.key, v); });
    return pos;
}

function sync(list) {
    const keys = list.map((m) => m.key + ':' + m.zone).join('|');
    const structureChanged = keys !== [...members.values()].map((e) => e.data.key + ':' + e.data.zone).join('|');

    if (structureChanged) {
        members.forEach((e) => scene.remove(e.group));
        members.clear();
        clickables.length = 0;
        const pos = layout(list);
        list.forEach((m) => {
            const entry = createWorkstation(m);
            entry.data = m;
            const at = pos.get(m.key);
            entry.group.position.copy(at);
            if (at.stagger) { entry.parts.tag.position.y += 0.75; entry.parts.bubble.position.y += 0.75; }
            scene.add(entry.group);
            members.set(m.key, entry);
        });
        fitCamera();
    }
    list.forEach((m) => applyMember(members.get(m.key), m));
    if (!panelEl.hidden && panelEl.dataset.key) openPanel(panelEl.dataset.key);
}

// ---------- Bong bóng lời thoại: lần lượt hiện hoạt động của người đang làm ----------
let bubbleIndex = 0;
function rotateBubbles() {
    const busy = [...members.values()].filter((e) => ['working', 'thinking', 'blocked'].includes(e.data.status) && e.data.activity);
    members.forEach((e) => { e.parts.bubble.element.hidden = true; });
    if (!busy.length) return;
    const show = [busy[bubbleIndex % busy.length]]; // mỗi lúc 1 bong bóng cho đỡ rối
    new Set(show).forEach((e) => {
        const icon = { working: '💡', thinking: '🧠', blocked: '⛔' }[e.data.status];
        const text = e.data.activity.length > 46 ? e.data.activity.slice(0, 45) + '…' : e.data.activity;
        e.parts.bubble.element.innerHTML = `${icon} ${esc(text)}`;
        e.parts.bubble.element.hidden = false;
    });
    bubbleIndex++;
}
setInterval(rotateBubbles, 4500);

// ---------- Bảng chi tiết ----------
function openPanel(key) {
    const e = members.get(key);
    if (!e) return;
    const m = e.data;
    const color = css(STATUS_COLORS[m.status]);
    panelEl.dataset.key = key;
    const tasks = m.tasks.length
        ? '<ul class="clean">' + m.tasks.map((t) => `<li><a href="${esc(t.url)}">${esc(t.title)}</a><br><span class="small muted">${esc(t.status)}${t.campaign ? ' · ' + esc(t.campaign) : ''}</span>${t.overdue ? ' <span class="badge badge-red">Quá hạn</span>' : ''}</li>`).join('') + '</ul>'
        : '<p class="muted small">Không có nhiệm vụ đang mở.</p>';
    const zone = { studio: '🎬 Trường quay', lab: '🎨 Creative Lab', team: '👥 Team Hub' }[m.zone] ?? '';
    panelEl.style.setProperty('--st', color);
    panelEl.innerHTML = `
        <div class="o-panel-head">
            <button class="close" type="button" aria-label="Đóng">×</button>
            <div class="o-avatar">${m.kind === 'agent' ? (m.is_manager ? '👑' : '🤖') : esc(initials(m.name))}</div>
            <div><h2>${esc(m.name)}</h2><p class="small">${esc(m.role)}${m.model ? ' · ' + esc(m.model) : ''}</p></div>
        </div>
        <div class="o-panel-body">
            <p><span class="o-status">${esc(LABELS[m.status])}</span> <span class="small muted">${m.is_manager ? '🧭 Strategy Hub' : zone}</span></p>
            ${m.activity ? `<p class="small o-activity">${esc(m.activity)}</p>` : ''}
            <h3>Nhiệm vụ đang mở</h3>${tasks}
            <p><a class="btn btn-sm" href="${esc(m.url)}">${m.kind === 'agent' ? 'Cấu hình Agent' : 'Xem nhiệm vụ'}</a></p>
        </div>`;
    panelEl.hidden = false;
    panelEl.querySelector('.close').addEventListener('click', () => { panelEl.hidden = true; });
}

if (renderer) {
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    let downAt = null;
    renderer.domElement.addEventListener('pointerdown', (e) => { downAt = [e.clientX, e.clientY]; });
    renderer.domElement.addEventListener('pointerup', (e) => {
        if (!downAt || Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]) > 5) return; // là thao tác kéo
        const rect = renderer.domElement.getBoundingClientRect();
        pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
        raycaster.setFromCamera(pointer, camera);
        const hit = raycaster.intersectObjects(clickables, false)[0];
        if (hit) openPanel(hit.object.userData.memberKey);
    });
}

// ---------- HUD + danh sách ----------
function renderHud(s) {
    hudEl.innerHTML = [
        ['⚡', 'AI đang chạy', s.running_runs, '#86efac'],
        ['🧭', 'Kế hoạch đang lập', s.generating_plans, '#c4b5fd'],
        ['🎬', 'Video sản xuất', s.videos_in_production ?? 0, '#f9a8d4'],
        ['✅', 'Chờ duyệt', s.pending_approvals, '#fcd34d'],
        ['📌', 'Nhiệm vụ mở', s.open_tasks, '#67e8f9'],
        ['⏰', 'Quá hạn', s.overdue_tasks, '#fca5a5'],
    ].map(([icon, k, v, c]) => `<div class="o-chip" style="--c:${c}"><span class="ic">${icon}</span><span><b>${esc(v)}</b><small>${esc(k)}</small></span></div>`).join('');
    drawKpi(s);
}
function renderTable(list) {
    tableEl.innerHTML = list.map((m) => `<tr>
        <td><a href="${esc(m.url)}">${esc(m.name)}</a><div class="small muted">${esc(m.role)}</div></td>
        <td>${m.kind === 'agent' ? (m.is_manager ? 'AI Manager' : (m.zone === 'studio' ? 'AI Agent · Trường quay' : 'AI Agent')) : 'Nhân sự'}</td>
        <td><span class="badge" style="background:${css(STATUS_COLORS[m.status])};color:#fff">${esc(LABELS[m.status])}</span></td>
        <td class="small">${esc(m.activity || '—')}</td></tr>`).join('') || '<tr><td colspan="4" class="empty">Chưa có thành viên.</td></tr>';
}

// ---------- Dữ liệu ----------
async function refresh() {
    try {
        const res = await fetch(STATE_URL, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (res.status === 401) { msgEl.textContent = 'Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang.'; msgEl.hidden = false; return; }
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const state = await res.json();
        renderHud(state.summary);
        renderTable(state.members);
        if (renderer) {
            const first = members.size === 0;
            sync(state.members);
            msgEl.hidden = true;
            if (first) rotateBubbles();
        }
    } catch (err) {
        msgEl.textContent = 'Không tải được dữ liệu văn phòng. Đang thử lại…';
        msgEl.hidden = false;
    }
}

// ---------- Vòng lặp hoạt ảnh ----------
const clock = new THREE.Clock();
const tmpV = new THREE.Vector3();
const SEAT = new THREE.Vector3(0, SIT_Y, 0.95);
// Nhân viên (và Agent) rảnh: rời ghế đi chơi game, ăn uống, tập gym, xem phim, họp; có việc thì quay về bàn.
// Đi theo các điểm trung gian (via) để vào phòng qua cửa thay vì xuyên vách.
const SIT_PLAYS = new Set(['chill', 'meet', 'eat', 'movie', 'sofa', 'chess']);
const PLAY_LEAN = { pool: -0.4, chess: -0.15 }; // nghiêng người khi chơi
const PLAY_ARMS = { pingpong: 'pingpong', arcade: 'arcade', foosball: 'foosball', pool: 'pool', dart: 'dart', shoot: 'shoot', coffee: 'coffee', sofa: 'arcade', chess: 'think', chill: 'chill', meet: 'review', eat: 'eat', movie: 'rest', run: 'walk', lift: 'lift', stretch: 'stretch' };
function updateWander(entry, dt, t) {
    const { data, parts: p, group } = entry;
    if (data.is_manager || REDUCED_MOTION) return false;
    const w = p.wander ??= { away: false, returning: false, path: [], wait: 0, play: null, face: 0, spot: null };
    const wantAway = data.status === 'idle' && gameSpots.length > 0;
    if (!w.away && !wantAway) return false;
    const a = p.avatar.position;
    const local = (pt, jitter = 0) => new THREE.Vector3(pt.x - group.position.x + (Math.random() - 0.5) * jitter, STAND_Y, pt.z - group.position.z + (Math.random() - 0.5) * jitter);
    const exitPath = (sp) => (sp?.via ?? []).slice().reverse().map((v) => local(v));

    if (wantAway) {
        if (!w.away) { w.away = true; w.returning = false; w.wait = 0.3; w.path = []; w.spot = null; w.play = null; }
        if (w.returning) { w.returning = false; w.path = []; } // đang về bàn thì lại rảnh: đi chơi tiếp
        if (!w.path.length && !w.play && w.wait <= 0) {
            const taken = new Set([...members.values()].map((e) => e.parts.wander?.spot).filter(Boolean));
            const free = gameSpots.filter((sp) => sp.play === 'stroll' || !taken.has(sp));
            const sp = free[Math.floor(Math.random() * free.length)];
            w.path = [...exitPath(w.spot), ...(sp.via ?? []).map((v) => local(v)), local(sp, sp.exact ? 0 : 0.4)];
            w.spot = sp;
        }
    } else if (!w.returning) {
        w.returning = true; w.play = null;
        w.path = [...exitPath(w.spot), SEAT.clone()];
        w.spot = null;
    }
    w.wait -= dt;

    let walking = false;
    const goal = w.path[0];
    if (goal) {
        tmpV.set(goal.x - a.x, 0, goal.z - a.z);
        const dist = tmpV.length();
        if (dist > 0.08) {
            walking = true;
            const step = Math.min(dist, 2.2 * dt);
            tmpV.normalize();
            a.x += tmpV.x * step; a.z += tmpV.z * step;
            p.avatar.rotation.y = Math.atan2(tmpV.x, tmpV.z) + Math.PI;
        } else {
            w.path.shift();
            if (!w.path.length) {
                if (w.returning) { // về tới ghế
                    w.away = false; w.returning = false; p.avatar.rotation.y = 0; a.copy(SEAT);
                    return false;
                }
                w.play = w.spot.play; w.face = w.spot.face;
                w.wait = (SIT_PLAYS.has(w.play) ? 9 : 5) + Math.random() * 8;
            }
        }
    } else if (w.play && w.wait <= 0) {
        w.play = null; // chán thì sang chỗ khác
    }

    // dáng đứng / ngồi / chạy và độ cao hông
    const still = !walking && w.play;
    const sitting = still && SIT_PLAYS.has(w.play);
    const running = still && w.play === 'run';
    setLegs(p, walking || running ? 'walk' : sitting ? 'sit' : 'stand', t * (running ? 12 : 9));
    let baseY = STAND_Y;
    if (sitting) baseY = (w.play === 'chill' ? 0.8 : SIT_Y) + (w.spot?.y ?? 0);
    if (running) baseY = STAND_Y + 0.22; // đứng trên băng chạy
    p.avatar.position.y = baseY + (walking || running ? Math.abs(Math.sin(t * (running ? 12 : 9))) * 0.04 : 0);

    if (walking) {
        setArms(p, 'walk', t);
    } else if (w.play === 'stroll') {
        setArms(p, 'hang', t);
        p.head.rotation.y = Math.sin(t * 1.2 + p.phase) * 0.6;
    } else if (w.play) {
        p.avatar.rotation.y = w.face;
        setArms(p, PLAY_ARMS[w.play] ?? 'hang', running ? t * 1.3 : t, p.phase);
        p.avatar.rotation.x = PLAY_LEAN[w.play] ?? 0;
        if (w.play === 'shoot') p.avatar.position.y += Math.max(0, Math.sin(t * 3 + p.phase)) * 0.06;
        if (w.play === 'movie') p.head.rotation.x = -0.05;
        if (w.play === 'meet') p.head.rotation.y = Math.sin(t * 0.7 + p.phase) * 0.5;
    } else { setArms(p, 'hang', t); }
    // nhãn tên và vòng trạng thái đi theo nhân vật
    for (const o of [p.tag, p.bubble, p.floorRing, p.ring, p.bulb]) { o.position.x = a.x; o.position.z = a.z; }
    return true;
}

function animate() {
    const dt = Math.min(clock.getDelta(), 0.05);
    const t = clock.elapsedTime;
    members.forEach((entry) => {
        const { data, parts: p } = entry;
        const s = data.status, ph = p.phase;
        p.avatar.rotation.x = 0;
        p.avatar.position.y = SIT_Y;
        p.head.rotation.set(0, 0, 0);
        p.floorRing.scale.setScalar(1);
        setLegs(p, 'sit');
        setArms(p, 'rest', t, ph);
        const wandering = updateWander(entry, dt, t);

        if (wandering) {
            // đang đi dạo / chơi game: hoạt ảnh do updateWander lo
        } else if (s === 'working') {
            setArms(p, 'type', t, ph);
            p.avatar.rotation.x = -0.12;
            p.head.rotation.x = 0.1 + Math.sin(t * 2 + ph) * 0.04;
            p.screenMat.emissiveIntensity = 0.65 + Math.abs(Math.sin(t * 9 + ph)) * 0.35;
            p.bulb.position.y = 2.05 + Math.sin(t * 3 + ph) * 0.08;
            p.bulb.material.emissiveIntensity = 2 + Math.sin(t * 5 + ph) * 1;
            p.floorRing.scale.setScalar(1 + Math.sin(t * 3 + ph) * 0.05);
        } else if (s === 'thinking') {
            setArms(p, 'think', t, ph);
            p.avatar.position.y = SIT_Y + Math.sin(t * 2.5) * 0.01;
            p.head.rotation.y = Math.sin(t * 1.5) * 0.3;
            p.head.rotation.x = -0.12;
            p.ring.rotation.z = t * 3;
            p.ring.position.y = 1.85 + Math.sin(t * 3) * 0.08;
            p.screenMat.emissiveIntensity = 0.5 + Math.sin(t * 4) * 0.4;
        } else if (s === 'reviewing') {
            setArms(p, 'review', t, ph);
            p.head.rotation.y = Math.sin(t * 1.2 + ph) * 0.5;
        } else if (s === 'blocked') {
            setArms(p, 'blocked', t, ph);
            p.avatar.rotation.x = -0.25;
            p.head.rotation.x = 0.35;
            p.ringMat.opacity = Math.sin(t * 6) > 0 ? 0.9 : 0.2;
        } else if (s === 'idle') {
            setArms(p, 'rest', t, ph);
            p.avatar.rotation.x = 0.12; // ngả lưng thư giãn
            p.head.rotation.y = Math.sin(t * 0.5 + ph) * 0.25;
            p.body.scale.y = 1 + Math.sin(t * 1.6 + ph) * 0.01;
        } else if (s === 'offline') {
            setArms(p, 'hang', t, ph);
            p.avatar.rotation.x = -0.2;
            p.head.rotation.x = 0.4;
        }

        if (p.holo) {
            const busy = s === 'thinking';
            p.holo.rotation.y = t * (busy ? 2.5 : 0.6);
            p.holo.rotation.x = t * (busy ? 1.2 : 0.3);
            p.holo.position.y = 2.1 + Math.sin(t * 2) * 0.12;
            p.holo.material.emissiveIntensity = busy ? 1.2 + Math.sin(t * 6) * 0.6 : 0.6;
            p.halo.material.color.setHex(busy ? 0xe879f9 : 0xa78bfa);
            p.board.position.y = 2.6 + Math.sin(t * 1.3) * 0.06;
        }
    });

    // hạt ý tưởng bay lên rồi quay lại sàn
    if (!REDUCED_MOTION) {
        const arr = sparkGeo.attributes.position.array;
        for (let i = 0; i < sparkCount; i++) {
            if (FALLING) { // rơi xuống, đung đưa theo gió
                arr[i * 3 + 1] -= sparkSpeed[i] * dt;
                arr[i * 3] += Math.sin(t * 0.9 + i) * 0.006;
                arr[i * 3 + 2] += Math.cos(t * 0.7 + i * 1.3) * 0.004;
                if (arr[i * 3 + 1] < 0.05) arr[i * 3 + 1] = 6.5;
            } else {
                arr[i * 3 + 1] += sparkSpeed[i] * dt;
                arr[i * 3] += Math.sin(t * 0.6 + i) * 0.002;
                if (arr[i * 3 + 1] > 6.5) arr[i * 3 + 1] = 0.2;
            }
        }
        sparkGeo.attributes.position.needsUpdate = true;
    }

    season.update(dt, t, REDUCED_MOTION);
    if (!REDUCED_MOTION) amenities?.update(dt, t);

    // màn mở đầu: camera lướt vào văn phòng
    if (intro < 1 && !userMovedCamera) {
        intro = Math.min(1, intro + dt * 0.45);
        const k = 1 - Math.pow(1 - intro, 3);
        camera.position.lerpVectors(introFrom, camTarget, k);
    }
    controls?.update();
    renderer.render(scene, camera);
    labelRenderer.render(scene, camera);
    requestAnimationFrame(animate);
}

// Căn camera để thấy trọn văn phòng (chỉ khi người dùng chưa tự xoay/phóng).
let userMovedCamera = false;
let intro = REDUCED_MOTION ? 1 : 0;
const camTarget = new THREE.Vector3();
const introFrom = new THREE.Vector3();
controls?.addEventListener('start', () => { userMovedCamera = true; intro = 1; });
function fitCamera() {
    if (userMovedCamera) return;
    const halfWidth = W / 2;
    const vFov = THREE.MathUtils.degToRad(camera.fov);
    const hFov = 2 * Math.atan(Math.tan(vFov / 2) * camera.aspect);
    const byWidth = (halfWidth / Math.tan(hFov / 2)) * 1.02;
    const total = currentDepth + AMENITY_DEPTH, zc = AMENITY_DEPTH / 2; // văn phòng + dãy phòng tiện ích phía trước
    const byDepth = (total / 2 / Math.tan(vFov / 2)) * 1.15;
    const dist = Math.min(88, Math.max(22, byWidth, byDepth * 0.9));
    const dir = new THREE.Vector3(0, 0.74, 0.67).normalize();
    camTarget.copy(dir.multiplyScalar(dist)).add(new THREE.Vector3(0, 0, 3 + zc));
    controls?.target.set(0, 0.8, 1 + zc);
    if (intro < 1) {
        introFrom.set(camTarget.x + 18, camTarget.y + 14, camTarget.z + 22);
        if (intro === 0) camera.position.copy(introFrom);
    } else {
        camera.position.copy(camTarget);
    }
}

function resize() {
    const w = root.clientWidth, h = root.clientHeight;
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    fitCamera();
    renderer?.setSize(w, h);
    labelRenderer.setSize(w, h);
}

if (renderer) {
    new ResizeObserver(resize).observe(root);
    resize();
    animate();
}
refresh();
setInterval(() => { if (!document.hidden) refresh(); }, POLL_MS);
