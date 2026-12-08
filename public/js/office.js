// Văn phòng AI 3D — mô phỏng AI Agent và nhân sự làm việc theo dữ liệu thật.
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/OrbitControls.js';
import { CSS2DRenderer, CSS2DObject } from 'three/addons/CSS2DRenderer.js';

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

const STATUS_COLORS = {
    working: 0x22c55e, thinking: 0xa855f7, reviewing: 0xf59e0b,
    blocked: 0xef4444, idle: 0x94a3b8, offline: 0x475569,
};
const css = (hex) => '#' + hex.toString(16).padStart(6, '0');
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const hash = (s) => [...s].reduce((h, c) => (h * 31 + c.charCodeAt(0)) >>> 0, 7);

const SHIRTS = [0x2563eb, 0xdb2777, 0x0d9488, 0xea580c, 0x7c3aed, 0x16a34a, 0x0891b2, 0xca8a04];
const ROBOTS = [0x60a5fa, 0x38bdf8, 0x818cf8, 0x2dd4bf, 0xa5b4fc, 0x93c5fd];
const HAIR = [0x1f2937, 0x3f2a1d, 0x111827, 0x6b4423, 0x2d1b0e];

// ---------- Renderer / scene ----------
let renderer;
try {
    renderer = new THREE.WebGLRenderer({ antialias: true });
} catch (e) {
    msgEl.textContent = 'Trình duyệt không hỗ trợ WebGL nên không hiển thị được 3D. Xem dạng danh sách bên dưới.';
}

const scene = new THREE.Scene();
scene.background = new THREE.Color(0x1e293b);
scene.fog = new THREE.Fog(0x1e293b, 45, 90);

const camera = new THREE.PerspectiveCamera(45, 1, 0.1, 200);
camera.position.set(0, 14, 17);

const labelRenderer = new CSS2DRenderer({ element: labelHost });
let controls;

if (renderer) {
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    canvasHost.appendChild(renderer.domElement);

    controls = new OrbitControls(camera, renderer.domElement);
    controls.target.set(0, 0.8, 0);
    controls.enableDamping = true;
    controls.maxPolarAngle = Math.PI / 2.15;
    controls.minDistance = 6;
    controls.maxDistance = 55;
}

// Ánh sáng
scene.add(new THREE.HemisphereLight(0xffffff, 0x334155, 1.6));
const sun = new THREE.DirectionalLight(0xffffff, 2.2);
sun.position.set(12, 22, 10);
sun.castShadow = true;
sun.shadow.mapSize.set(2048, 2048);
Object.assign(sun.shadow.camera, { left: -30, right: 30, top: 30, bottom: -30 });
scene.add(sun);

// ---------- Helpers dựng hình ----------
const mat = (color, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.7, metalness: 0.05, ...extra });
function box(w, h, d, material, x = 0, y = 0, z = 0) {
    const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), material);
    m.position.set(x, y, z);
    m.castShadow = true;
    m.receiveShadow = true;
    return m;
}
function label(html, className = 'o-label') {
    const el = document.createElement('div');
    el.className = className;
    el.innerHTML = html;
    return new CSS2DObject(el);
}

// ---------- Phòng ----------
const room = new THREE.Group();
scene.add(room);
let floorDepth = 0;

function buildRoom(depth) {
    if (depth === floorDepth) return;
    floorDepth = depth;
    room.clear();
    const W = 44, D = depth;

    const floor = new THREE.Mesh(new THREE.PlaneGeometry(W, D), mat(0xd6d3d1));
    floor.rotation.x = -Math.PI / 2;
    floor.receiveShadow = true;
    room.add(floor);

    // Thảm phân khu
    const rug = (color, x) => {
        const r = new THREE.Mesh(new THREE.PlaneGeometry(16, D - 4), mat(color, { roughness: 1 }));
        r.rotation.x = -Math.PI / 2;
        r.position.set(x, 0.01, 1);
        r.receiveShadow = true;
        room.add(r);
    };
    rug(0xbfdbfe, -13);
    rug(0xccfbf1, 13);

    // Tường + cửa sổ
    const wallMat = mat(0xe2e8f0);
    room.add(box(W, 5, 0.3, wallMat, 0, 2.5, -D / 2));
    room.add(box(0.3, 5, D, wallMat, -W / 2, 2.5, 0));
    room.add(box(0.3, 5, D, wallMat, W / 2, 2.5, 0));
    const glass = new THREE.MeshStandardMaterial({ color: 0x7dd3fc, emissive: 0x38bdf8, emissiveIntensity: 0.35 });
    for (let x = -18; x <= 18; x += 6) room.add(box(3.6, 2, 0.1, glass, x, 2.8, -D / 2 + 0.2));

    // Biển khu vực
    const sign = (text, x) => {
        const l = label(`<small style="letter-spacing:.12em">${esc(text)}</small>`, 'o-label');
        l.element.style.background = 'rgba(30,41,59,.65)';
        l.position.set(x, 4.3, -D / 2 + 0.5);
        room.add(l);
    };
    sign('KHU AI AGENT', -13);
    sign('AI MANAGER', 0);
    sign('KHU NHÂN SỰ', 13);

    // Cây xanh
    const plant = (x, z) => {
        const g = new THREE.Group();
        g.add(box(0.7, 0.8, 0.7, mat(0x92400e), 0, 0.4, 0));
        const leaf = new THREE.Mesh(new THREE.IcosahedronGeometry(0.75, 0), mat(0x15803d, { flatShading: true }));
        leaf.position.y = 1.4;
        leaf.castShadow = true;
        g.add(leaf);
        g.position.set(x, 0, z);
        room.add(g);
    };
    plant(-20.8, -D / 2 + 1.2); plant(20.8, -D / 2 + 1.2); plant(-20.8, D / 2 - 1.2); plant(20.8, D / 2 - 1.2);
}

// ---------- Nhân vật & bàn làm việc ----------
const members = new Map(); // key -> {data, group, parts}
const clickables = [];

function createWorkstation(m) {
    const g = new THREE.Group();
    const h = hash(m.key);
    const isAgent = m.kind === 'agent';

    // Bàn
    const wood = mat(0xa47148);
    g.add(box(2.2, 0.1, 1.1, wood, 0, 0.75, 0));
    for (const [x, z] of [[-1, -0.45], [1, -0.45], [-1, 0.45], [1, 0.45]]) g.add(box(0.08, 0.75, 0.08, mat(0x57534e), x, 0.375, z));

    // Màn hình (màu theo trạng thái)
    g.add(box(0.12, 0.3, 0.12, mat(0x334155), 0, 0.95, -0.3));
    g.add(box(1.05, 0.65, 0.06, mat(0x1e293b), 0, 1.3, -0.32));
    const screenMat = new THREE.MeshStandardMaterial({ color: 0x0b1120, emissive: 0x22c55e, emissiveIntensity: 0.8 });
    const screen = new THREE.Mesh(new THREE.PlaneGeometry(0.95, 0.55), screenMat);
    screen.position.set(0, 1.3, -0.285);
    g.add(screen);
    g.add(box(0.65, 0.03, 0.22, mat(0x475569), 0, 0.815, 0.1)); // bàn phím
    g.add(box(0.14, 0.18, 0.14, mat(0xf8fafc), 0.85, 0.89, -0.1)); // cốc

    // Ghế
    const chairMat = mat(0x1f2937);
    g.add(box(0.65, 0.08, 0.6, chairMat, 0, 0.5, 0.95));
    g.add(box(0.65, 0.75, 0.08, chairMat, 0, 0.92, 1.25));
    g.add(box(0.08, 0.45, 0.08, mat(0x6b7280), 0, 0.25, 0.95));

    // Nhân vật (avatar) — đặt ở gốc tọa độ ghế để dễ tạo dáng
    const avatar = new THREE.Group();
    avatar.position.set(0, 0.54, 0.95);
    const bodyColor = isAgent ? ROBOTS[h % ROBOTS.length] : SHIRTS[h % SHIRTS.length];
    const bodyMat = mat(bodyColor, isAgent ? { metalness: 0.55, roughness: 0.35 } : {});
    const body = new THREE.Mesh(new THREE.CapsuleGeometry(0.27, 0.45, 4, 12), bodyMat);
    body.position.y = 0.5;
    body.castShadow = true;
    avatar.add(body);

    const head = new THREE.Group();
    head.position.y = 1.08;
    const headMat = isAgent ? mat(0xe2e8f0, { metalness: 0.6, roughness: 0.3 }) : mat(0xf1c27d);
    const skull = isAgent
        ? box(0.44, 0.4, 0.4, headMat)
        : new THREE.Mesh(new THREE.SphereGeometry(0.24, 20, 16), headMat);
    skull.castShadow = true;
    head.add(skull);
    const extraMats = [];
    if (isAgent) {
        const visorMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, emissive: 0x22d3ee, emissiveIntensity: 1.2 });
        extraMats.push(visorMat);
        head.add(box(0.36, 0.1, 0.04, visorMat, 0, 0.03, -0.205));
        head.add(box(0.03, 0.22, 0.03, mat(0x94a3b8), 0, 0.31, 0));
    } else {
        const hair = new THREE.Mesh(new THREE.SphereGeometry(0.255, 20, 16, 0, Math.PI * 2, 0, Math.PI / 2), mat(HAIR[h % HAIR.length]));
        hair.position.y = 0.02;
        head.add(hair);
    }
    avatar.add(head);

    // Tay (xoay quanh vai để gõ phím)
    const arms = [-1, 1].map((side) => {
        const pivot = new THREE.Group();
        pivot.position.set(side * 0.33, 0.78, 0);
        const arm = box(0.11, 0.11, 0.5, bodyMat, 0, 0, -0.25);
        pivot.add(arm);
        pivot.rotation.x = 0.35;
        avatar.add(pivot);
        return pivot;
    });
    g.add(avatar);

    // Đèn trạng thái trên đầu & vòng "đang suy nghĩ"
    const lampMat = new THREE.MeshBasicMaterial({ color: STATUS_COLORS[m.status] });
    const lamp = new THREE.Mesh(new THREE.SphereGeometry(0.1, 16, 12), lampMat);
    lamp.position.set(0, 2.25, 0.95);
    g.add(lamp);
    const ring = new THREE.Mesh(new THREE.TorusGeometry(0.42, 0.025, 8, 40), new THREE.MeshBasicMaterial({ color: 0xc084fc }));
    ring.position.set(0, 1.65, 0.95);
    ring.rotation.x = Math.PI / 2;
    ring.visible = false;
    g.add(ring);

    // Nhãn tên
    const tag = label('', m.is_manager ? 'o-label o-manager' : 'o-label');
    tag.position.set(0, 2.55, 0.95);
    tag.element.addEventListener('click', () => openPanel(m.key));
    g.add(tag);

    const parts = { avatar, head, arms, body, screenMat, lampMat, lamp, ring, tag, bodyMat, headMat, extraMats, phase: (h % 100) / 10 };
    parts.origColors = [bodyMat, headMat].map((mm) => mm.color.getHex());

    // Bục + hologram cho AI Manager
    if (m.is_manager) {
        g.scale.setScalar(1.25);
        const platform = new THREE.Mesh(new THREE.CylinderGeometry(2.3, 2.5, 0.16, 48), mat(0x312e81, { metalness: 0.3 }));
        platform.position.y = 0.02;
        platform.receiveShadow = true;
        g.add(platform);
        const halo = new THREE.Mesh(new THREE.TorusGeometry(2.4, 0.05, 8, 64), new THREE.MeshBasicMaterial({ color: 0xa78bfa }));
        halo.rotation.x = Math.PI / 2;
        halo.position.y = 0.12;
        g.add(halo);
        const holoMat = new THREE.MeshStandardMaterial({ color: 0xc4b5fd, emissive: 0x7c3aed, emissiveIntensity: 0.9, wireframe: true });
        const holo = new THREE.Mesh(new THREE.IcosahedronGeometry(0.55, 1), holoMat);
        holo.position.set(-1.6, 2.1, -0.2);
        g.add(holo);
        parts.holo = holo;
        parts.halo = halo;
    }

    g.traverse((o) => { if (o.isMesh) { o.userData.memberKey = m.key; clickables.push(o); } });
    return { group: g, parts };
}

function applyMember(entry, m) {
    entry.data = m;
    const p = entry.parts;
    const color = STATUS_COLORS[m.status] ?? STATUS_COLORS.idle;
    p.lampMat.color.setHex(color);
    p.ring.visible = m.status === 'thinking';

    const offline = m.status === 'offline';
    p.screenMat.emissive.setHex(offline ? 0x000000 : color);
    p.screenMat.emissiveIntensity = offline ? 0 : (m.status === 'idle' ? 0.25 : 0.8);
    [p.bodyMat, p.headMat].forEach((mm, i) => mm.color.setHex(offline ? 0x64748b : p.origColors[i]));
    p.extraMats.forEach((mm) => { mm.emissiveIntensity = offline ? 0 : 1.2; });

    const icon = m.kind === 'agent' ? '🤖 ' : '👤 ';
    p.tag.element.innerHTML = `${icon}${esc(m.name)}<small><span class="dot" style="background:${css(color)}"></span>${esc(LABELS[m.status] ?? m.status)}</small>`;
    p.tag.element.setAttribute('title', m.activity || m.role);
}

// ---------- Bố cục ----------
function layout(list) {
    const agents = list.filter((m) => m.kind === 'agent' && !m.is_manager);
    const people = list.filter((m) => m.kind === 'user');
    const manager = list.find((m) => m.is_manager);
    const cols = 3, dx = 5, dz = 4.6;
    const rows = Math.max(Math.ceil(agents.length / cols), Math.ceil(people.length / cols), 2);
    const depth = Math.max(20, rows * dz + 8);
    buildRoom(depth);
    const z0 = -depth / 2 + 4;

    const pos = new Map();
    const place = (arr, cx) => arr.forEach((m, i) => {
        const c = i % cols, r = Math.floor(i / cols);
        pos.set(m.key, new THREE.Vector3(cx + (c - 1) * dx, 0, z0 + r * dz));
    });
    place(agents, -13);
    place(people, 13);
    if (manager) pos.set(manager.key, new THREE.Vector3(0, 0, z0 + 2));
    return pos;
}

function sync(list) {
    const keys = list.map((m) => m.key).join('|');
    const structureChanged = keys !== [...members.keys()].join('|');

    if (structureChanged) {
        members.forEach((e) => scene.remove(e.group));
        members.clear();
        clickables.length = 0;
        const pos = layout(list);
        list.forEach((m) => {
            const entry = createWorkstation(m);
            entry.group.position.copy(pos.get(m.key));
            scene.add(entry.group);
            members.set(m.key, entry);
        });
    }
    list.forEach((m) => applyMember(members.get(m.key), m));
    if (!panelEl.hidden && panelEl.dataset.key) openPanel(panelEl.dataset.key);
}

// ---------- Bảng chi tiết ----------
function openPanel(key) {
    const e = members.get(key);
    if (!e) return;
    const m = e.data;
    panelEl.dataset.key = key;
    const tasks = m.tasks.length
        ? '<ul class="clean">' + m.tasks.map((t) => `<li><a href="${esc(t.url)}">${esc(t.title)}</a><br><span class="small muted">${esc(t.status)}${t.campaign ? ' · ' + esc(t.campaign) : ''}</span>${t.overdue ? ' <span class="badge badge-red">Quá hạn</span>' : ''}</li>`).join('') + '</ul>'
        : '<p class="muted small">Không có nhiệm vụ đang mở.</p>';
    panelEl.innerHTML = `
        <button class="close" type="button" aria-label="Đóng">×</button>
        <h2>${m.kind === 'agent' ? '🤖' : '👤'} ${esc(m.name)}</h2>
        <p class="muted small">${esc(m.role)}${m.model ? ' · ' + esc(m.model) : ''}</p>
        <p><span class="badge" style="background:${css(STATUS_COLORS[m.status])};color:#fff">${esc(LABELS[m.status])}</span></p>
        ${m.activity ? `<p class="small">${esc(m.activity)}</p>` : ''}
        <h3>Nhiệm vụ đang mở</h3>${tasks}
        <p><a class="btn btn-secondary btn-sm" href="${esc(m.url)}">${m.kind === 'agent' ? 'Cấu hình Agent' : 'Xem nhiệm vụ'}</a></p>`;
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
        ['AI Run đang chạy', s.running_runs],
        ['Kế hoạch đang lập', s.generating_plans],
        ['Video đang sản xuất', s.videos_in_production ?? 0],
        ['Chờ duyệt', s.pending_approvals],
        ['Nhiệm vụ mở', s.open_tasks],
        ['Quá hạn', s.overdue_tasks],
    ].map(([k, v]) => `<div class="o-chip">${esc(k)}: <b>${esc(v)}</b></div>`).join('');
}
function renderTable(list) {
    tableEl.innerHTML = list.map((m) => `<tr>
        <td><a href="${esc(m.url)}">${esc(m.name)}</a><div class="small muted">${esc(m.role)}</div></td>
        <td>${m.kind === 'agent' ? (m.is_manager ? 'AI Manager' : 'AI Agent') : 'Nhân sự'}</td>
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
        if (renderer) { sync(state.members); msgEl.hidden = true; }
    } catch (err) {
        msgEl.textContent = 'Không tải được dữ liệu văn phòng. Đang thử lại…';
        msgEl.hidden = false;
    }
}

// ---------- Vòng lặp hoạt ảnh ----------
const clock = new THREE.Clock();
function animate() {
    const t = clock.getElapsedTime();
    members.forEach(({ data, parts: p }) => {
        const s = data.status, ph = p.phase;
        p.avatar.rotation.x = 0;
        p.avatar.position.y = 0.54;
        p.head.rotation.set(0, 0, 0);
        p.arms.forEach((a) => { a.rotation.x = 0.35; });
        p.lamp.visible = true;

        if (s === 'working') {
            p.arms[0].rotation.x = 0.3 + Math.sin(t * 14 + ph) * 0.18;
            p.arms[1].rotation.x = 0.3 + Math.sin(t * 14 + ph + Math.PI) * 0.18;
            p.head.rotation.x = Math.sin(t * 2 + ph) * 0.05;
            p.screenMat.emissiveIntensity = 0.65 + Math.abs(Math.sin(t * 9 + ph)) * 0.35;
        } else if (s === 'thinking') {
            p.avatar.position.y = 0.54 + Math.sin(t * 2.5) * 0.05;
            p.head.rotation.y = Math.sin(t * 1.5) * 0.3;
            p.ring.rotation.z = t * 3;
            p.ring.position.y = 1.65 + Math.sin(t * 3) * 0.08;
            p.screenMat.emissiveIntensity = 0.5 + Math.sin(t * 4) * 0.4;
        } else if (s === 'reviewing') {
            p.head.rotation.y = Math.sin(t * 1.2 + ph) * 0.5;
            p.arms.forEach((a) => { a.rotation.x = 0.7; });
        } else if (s === 'blocked') {
            p.avatar.rotation.x = 0.22;
            p.head.rotation.x = 0.35;
            p.arms.forEach((a) => { a.rotation.x = 1.0; });
            p.lamp.visible = Math.sin(t * 6) > 0;
        } else if (s === 'idle') {
            p.avatar.rotation.x = -0.14;
            p.head.rotation.y = Math.sin(t * 0.5 + ph) * 0.25;
            p.arms.forEach((a) => { a.rotation.x = 1.1; });
            p.body.scale.y = 1 + Math.sin(t * 1.6 + ph) * 0.02;
        } else if (s === 'offline') {
            p.avatar.rotation.x = -0.1;
            p.arms.forEach((a) => { a.rotation.x = 1.2; });
            p.lamp.visible = false;
        }

        if (p.holo) {
            const busy = s === 'thinking';
            p.holo.rotation.y = t * (busy ? 2.5 : 0.6);
            p.holo.rotation.x = t * (busy ? 1.2 : 0.3);
            p.holo.position.y = 2.1 + Math.sin(t * 2) * 0.12;
            p.holo.material.emissiveIntensity = busy ? 1.2 + Math.sin(t * 6) * 0.6 : 0.6;
            p.halo.material.color.setHex(busy ? 0xe879f9 : 0xa78bfa);
        }
    });
    controls?.update();
    renderer.render(scene, camera);
    labelRenderer.render(scene, camera);
    requestAnimationFrame(animate);
}

// Căn camera để thấy trọn chiều ngang văn phòng (chỉ khi người dùng chưa tự xoay/phóng).
let userMovedCamera = false;
controls?.addEventListener('start', () => { userMovedCamera = true; });
function fitCamera() {
    if (userMovedCamera) return;
    const halfWidth = 23;
    const vFov = THREE.MathUtils.degToRad(camera.fov);
    const hFov = 2 * Math.atan(Math.tan(vFov / 2) * camera.aspect);
    const dist = Math.min(55, Math.max(20, (halfWidth / Math.tan(hFov / 2)) * 1.05));
    const dir = new THREE.Vector3(0, 0.68, 0.73).normalize();
    camera.position.copy(dir.multiplyScalar(dist)).add(new THREE.Vector3(0, 0, 2));
    controls?.target.set(0, 0.8, 0);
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
