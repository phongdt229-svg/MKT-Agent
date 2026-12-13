// Nhân vật 3D tỉ lệ người thật (≈1,75 m): đầu/cổ/vai/ngực/eo/hông, tay 2 khúc, chân 2 khúc, bàn tay, bàn chân,
// mặt có mắt-mũi-miệng-tai, tóc và trang phục nam/nữ. Agent là robot dùng chung bộ xương.
// Gốc toạ độ nhân vật = hông; mặt hướng -z; chân/tay buông xuống theo -y.

export const SHIRTS = [0xffffff, 0xbfdbfe, 0xfde68a, 0xfecaca, 0xbbf7d0, 0xe9d5ff, 0xfed7aa, 0x93c5fd];
export const SUITS = [0x1e293b, 0x475569, 0x6b7280, 0x1e3a5f, 0x78716c, 0x2f4f4f, 0x8b7d6b];
export const SUITS_F = [0x1f2937, 0x64748b, 0x7f1d1d, 0xc8b8a0, 0x1e3a5f, 0x0f766e, 0xd4a5a5, 0x9ca3af];
export const STAND_Y = 0.86;  // độ cao hông khi đứng
export const SIT_Y = 0.62;    // độ cao hông khi ngồi ghế (mặt ghế 0,55)

export function buildPerson(THREE, { female, isAgent, h, accent, skinHex, hairHex }) {
    const std = (color, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.65, metalness: 0.02, ...extra });
    const add = (parent, geo, material, x = 0, y = 0, z = 0) => {
        const m = new THREE.Mesh(geo, material);
        m.position.set(x, y, z);
        m.castShadow = true;
        parent.add(m);
        return m;
    };
    const sph = (r, ws = 20, hs = 14) => new THREE.SphereGeometry(r, ws, hs);
    const cyl = (rt, rb, hh, seg = 20) => new THREE.CylinderGeometry(rt, rb, hh, seg);

    const skin = std(skinHex, { roughness: 0.75 });
    // Trang phục công sở: vest/blazer + sơ mi, quần/váy bút chì cùng tông
    const suitHex = female ? SUITS_F[((h >> 3) + h) % SUITS_F.length] : SUITS[(h + (h >> 4)) % SUITS.length];
    const shirtHex = isAgent ? 0xf8fafc : suitHex;
    const shirt = std([0xffffff, 0xffffff, 0xbfdbfe, 0xfce7f3, 0xe0f2fe][(h >> 2) % 5], { roughness: 0.7 });
    const top = std(shirtHex, isAgent ? { metalness: 0.35, roughness: 0.25 } : { roughness: 0.8 });
    const useSkirt = female && !isAgent && h % 2 === 0;
    const bottomHex = isAgent ? 0xcbd5e1 : suitHex;
    const bottom = std(bottomHex, { roughness: 0.85, side: THREE.DoubleSide, metalness: isAgent ? 0.3 : 0.02 });
    const shoe = std(isAgent ? 0x64748b : (female ? [0x111827, 0x7f1d1d, 0x1f2937][h % 3] : [0x111827, 0x3b2a1e][h % 2]), { roughness: 0.35, metalness: 0.1 });
    const hairMat = std(hairHex, { roughness: 0.55 });
    const metal = std(0x94a3b8, { metalness: 0.6, roughness: 0.3 });

    const avatar = new THREE.Group();

    // ---- Thân ----
    const body = new THREE.Group(); // thở: scale.y
    avatar.add(body);
    const pelvis = add(body, sph(0.15), bottom, 0, -0.01, 0);
    pelvis.scale.set(female ? 1.15 : 1.0, 0.8, 0.8);
    const abdomen = add(body, cyl(female ? 0.12 : 0.15, female ? 0.15 : 0.16, 0.26), top, 0, 0.15, 0);
    abdomen.scale.z = 0.72;
    const chest = add(body, cyl(female ? 0.16 : 0.205, female ? 0.12 : 0.15, 0.3), top, 0, 0.42, 0);
    chest.scale.z = 0.7;
    for (const side of [-1, 1]) {
        add(body, sph(female ? 0.048 : 0.062), top, side * (female ? 0.165 : 0.21), 0.54, 0); // vai
        if (female && !isAgent) add(body, sph(0.04), top, side * 0.055, 0.42, -0.1).scale.set(1, 0.9, 0.7);
    }
    if (!isAgent) {
        // áo sơ mi lộ ra ở cổ chữ V của vest/blazer
        const v = add(body, new THREE.BoxGeometry(female ? 0.1 : 0.085, 0.27, 0.01), shirt, 0, 0.43, -0.128);
        v.rotation.x = 0.02;
        for (const side of [-1, 1]) { // ve áo
            const lap = add(body, new THREE.BoxGeometry(0.045, 0.26, 0.016), top, side * (female ? 0.07 : 0.065), 0.43, -0.13);
            lap.rotation.z = side * 0.16;
            lap.material = std(new THREE.Color(suitHex).multiplyScalar(0.75).getHex());
            const col = add(body, new THREE.BoxGeometry(0.055, 0.03, 0.045), shirt, side * 0.036, 0.575, -0.09);
            col.rotation.z = -side * 0.55;
        }
        if (!female) { // cà vạt
            add(body, new THREE.BoxGeometry(0.038, 0.24, 0.012), std(accent, { roughness: 0.4 }), 0, 0.4, -0.136);
            add(body, new THREE.BoxGeometry(0.052, 0.04, 0.014), std(accent, { roughness: 0.4 }), 0, 0.545, -0.136);
        } else { // dây chuyền
            const nk = add(body, new THREE.TorusGeometry(0.05, 0.004, 6, 20), std(0xfacc15, { metalness: 0.8, roughness: 0.3 }), 0, 0.5, -0.12);
            nk.rotation.x = Math.PI / 2 - 0.3;
        }
        // thắt lưng + khuy áo
        add(body, cyl(0.163, 0.163, 0.026), std(0x111827, { roughness: 0.4 }), 0, 0.045, 0).scale.z = 0.74;
        for (const y of [0.25, 0.16]) add(body, sph(0.009, 8, 6), std(0xe5e7eb, { metalness: 0.6 }), 0, y, -0.123);
    } else {
        add(body, sph(0.045), new THREE.MeshStandardMaterial({ color: 0x0b1120, emissive: accent, emissiveIntensity: 2 }), 0, 0.42, -0.1); // lõi ngực
    }
    add(body, sph(0.12), top, 0, 0.55, 0).scale.set(female ? 1.35 : 1.65, 0.45, 0.8); // vai bo tròn
    const neck = add(body, cyl(0.048, 0.055, 0.1, 14), isAgent ? metal : skin, 0, 0.64, 0);

    // ---- Đầu ----
    const head = new THREE.Group();
    head.position.y = 0.68;
    body.add(head);
    const headMat = isAgent ? std(0xffffff, { metalness: 0.4, roughness: 0.2 }) : skin;
    const skull = add(head, sph(0.112, 28, 20), headMat, 0, 0.115, 0);
    skull.scale.set(female ? 0.84 : 0.88, 1.06, 1.0);
    const extraMats = [];
    let visorMat = null;
    if (!isAgent) {
        const jaw = add(head, sph(0.082, 20, 14), skin, 0, 0.05, -0.02);
        jaw.scale.set(female ? 0.92 : 1.1, 0.85, 0.95);
        for (const side of [-1, 1]) {
            add(head, sph(0.022), skin, side * 0.097, 0.11, 0.005).scale.set(0.5, 1, 0.8); // tai
            const eyeW = add(head, sph(0.018, 12, 10), std(0xffffff, { roughness: 0.3 }), side * 0.04, 0.125, -0.096);
            eyeW.scale.set(1.15, 0.8, 0.5);
            const iris = add(head, sph(0.0105, 10, 8), std(h % 3 === 0 ? 0x5b3a1e : 0x111827, { roughness: 0.2 }), side * 0.04, 0.125, -0.103);
            iris.scale.z = 0.5;
            const brow = add(head, new THREE.BoxGeometry(0.04, 0.008, 0.01), hairMat, side * 0.042, 0.158, -0.097);
            brow.rotation.z = side * (female ? 0.14 : -0.06);
            if (female) {
                const lash = add(head, new THREE.BoxGeometry(0.036, 0.006, 0.01), std(0x111827), side * 0.04, 0.138, -0.1);
                lash.rotation.z = side * 0.1;
                add(head, sph(0.03, 10, 8), std(0xfb7185, { transparent: true, opacity: 0.35 }), side * 0.062, 0.075, -0.085).scale.set(1, 0.7, 0.3); // má hồng
            }
        }
        add(head, sph(0.017, 10, 8), skin, 0, 0.095, -0.113).scale.set(0.9, 1.15, 1.0); // mũi
        add(head, new THREE.BoxGeometry(female ? 0.05 : 0.044, female ? 0.014 : 0.009, 0.01), std(female ? 0xdc2646 : 0x9f4a4a), 0, 0.055, -0.101); // môi
        // tóc
        const capTheta = female ? 0.62 : 0.5;
        const cap = add(head, new THREE.SphereGeometry(0.12, 28, 18, 0, Math.PI * 2, 0, Math.PI * capTheta), hairMat, 0, 0.118, 0.006);
        cap.scale.set(female ? 0.9 : 0.94, 1.06, 1.04);
        cap.rotation.x = 0.62; // hất ra sau để lộ trán
        if (female) {
            const style = h % 3;
            if (style === 0) { // dài xõa
                add(head, new THREE.CapsuleGeometry(0.095, 0.3, 6, 14), hairMat, 0, 0.0, 0.075).scale.set(0.95, 1, 0.6);
            } else if (style === 1) { // đuôi ngựa
                const tail = add(head, new THREE.CapsuleGeometry(0.035, 0.24, 4, 10), hairMat, 0, 0.0, 0.14);
                tail.rotation.x = -0.3;
                add(head, sph(0.03, 10, 8), std(accent), 0, 0.15, 0.115);
            } else { // tóc ngang vai (bob)
                add(head, new THREE.CylinderGeometry(0.108, 0.115, 0.14, 24, 1, true), Object.assign(hairMat.clone(), { side: THREE.DoubleSide }), 0, 0.055, 0.015);
            }
            add(head, new THREE.SphereGeometry(0.118, 20, 10, 0, Math.PI * 2, 0, 0.5), hairMat, 0, 0.128, -0.008).rotation.x = 0.3; // mái
        } else {
            if (h % 5 === 0) { // kính
                for (const side of [-1, 1]) add(head, new THREE.TorusGeometry(0.03, 0.004, 6, 16), std(0x111827), side * 0.04, 0.125, -0.108);
                add(head, new THREE.BoxGeometry(0.03, 0.004, 0.004), std(0x111827), 0, 0.128, -0.108);
            }
        }
        if (h % 4 === 0) { // tai nghe
            const band = add(head, new THREE.TorusGeometry(0.115, 0.01, 6, 20, Math.PI), std(0x111827), 0, 0.12, 0);
            band.rotation.z = 0;
            for (const side of [-1, 1]) add(head, cyl(0.03, 0.03, 0.025, 14), std(accent), side * 0.112, 0.115, 0.005).rotation.z = Math.PI / 2;
        }
    } else { // robot
        visorMat = new THREE.MeshStandardMaterial({ color: 0x0b1120, emissive: 0x94a3b8, emissiveIntensity: 1.6, roughness: 0.2 });
        const visor = add(head, new THREE.CapsuleGeometry(0.036, 0.1, 4, 12), visorMat, 0, 0.12, -0.092);
        visor.rotation.z = Math.PI / 2;
        add(head, cyl(0.006, 0.006, 0.1, 6), metal, 0, 0.27, 0);
        const tip = add(head, sph(0.022, 12, 10), new THREE.MeshStandardMaterial({ color: 0x111111, emissive: accent, emissiveIntensity: 2 }), 0, 0.32, 0);
        extraMats.push(tip.material);
        for (const side of [-1, 1]) add(head, cyl(0.04, 0.04, 0.03, 14), std(accent), side * 0.108, 0.115, 0).rotation.z = Math.PI / 2;
    }

    // ---- Tay: vai → khuỷu → bàn tay; phần tay áo ----
    const arms = [-1, 1].map((side) => {
        const pivot = new THREE.Group();
        pivot.position.set(side * (female ? 0.178 : 0.222), 0.53, 0);
        add(pivot, cyl(female ? 0.043 : 0.05, female ? 0.037 : 0.042, 0.28, 14), top, 0, -0.14, 0);
        const elbow = new THREE.Group();
        elbow.position.y = -0.28;
        add(elbow, sph(female ? 0.037 : 0.042, 12, 10), top, 0, 0, 0);
        add(elbow, cyl(female ? 0.035 : 0.04, female ? 0.027 : 0.03, 0.25, 14), isAgent ? metal : top, 0, -0.125, 0);
        if (!isAgent) add(elbow, cyl(female ? 0.03 : 0.034, female ? 0.03 : 0.034, 0.028, 14), shirt, 0, -0.245, 0); // măng sét
        const hand = add(elbow, sph(0.035, 12, 10), isAgent ? metal : skin, 0, -0.285, 0);
        hand.scale.set(0.85, 1.25, 0.55);
        pivot.userData.elbow = elbow;
        pivot.add(elbow);
        body.add(pivot);
        return pivot;
    });

    // ---- Chân: hông → đầu gối → cổ chân; giày ----
    const legs = [-1, 1].map((side) => {
        const hip = new THREE.Group();
        hip.position.set(side * 0.085, -0.02, 0);
        add(hip, cyl(0.085, 0.062, 0.43, 16), bottom, 0, -0.215, 0);
        const knee = new THREE.Group();
        knee.position.y = -0.43;
        add(knee, sph(0.062, 12, 10), useSkirt ? skin : bottom, 0, 0, 0);
        add(knee, cyl(0.06, 0.04, 0.4, 14), useSkirt ? skin : bottom, 0, -0.2, 0);
        const foot = add(knee, new THREE.BoxGeometry(0.095, 0.07, 0.26), shoe, 0, -0.43, -0.05);
        foot.geometry.translate(0, 0, 0);
        add(knee, sph(0.05, 10, 8), shoe, 0, -0.41, 0.06).scale.set(1, 0.8, 1);
        hip.userData.knee = knee;
        avatar.add(hip);
        return hip;
    });
    if (useSkirt) {
        const skirt = add(body, new THREE.CylinderGeometry(0.17, 0.2, 0.4, 28, 1, true), bottom, 0, -0.13, 0);
        skirt.scale.z = 0.85;
    }
    avatar.scale.setScalar(0.94);
    return { avatar, body, head, arms, legs, bodyMat: top, headMat, visorMat, extraMats };
}

// ---- Tư thế ----
export function setLegs(p, pose, swing = 0) {
    p.legs.forEach((hip, i) => {
        const knee = hip.userData.knee;
        if (pose === 'sit') { hip.rotation.x = Math.PI / 2 - 0.04; knee.rotation.x = -Math.PI / 2 + 0.1; hip.rotation.z = (i ? -1 : 1) * 0.05; }
        else if (pose === 'walk') {
            const ph = swing + i * Math.PI;
            hip.rotation.x = Math.sin(ph) * 0.55; hip.rotation.z = 0;
            knee.rotation.x = Math.max(0, -Math.sin(ph - 0.9)) * 0.9;
        } else { hip.rotation.x = 0; hip.rotation.z = 0; knee.rotation.x = 0; }
    });
}

// L/R: [vai, khuỷu]; rotation.x dương = giơ ra phía trước
export function setArms(p, pose, t = 0, ph = 0) {
    const [aL, aR] = p.arms;
    const set = (a, shoulder, elbow, sideSwing = 0) => { a.rotation.x = shoulder; a.rotation.z = sideSwing; a.userData.elbow.rotation.x = elbow; };
    switch (pose) {
        case 'type':
            set(aL, 0.55 + Math.sin(t * 13 + ph) * 0.03, 1.0 + Math.sin(t * 17 + ph) * 0.08, 0.08);
            set(aR, 0.55 + Math.sin(t * 11 + ph + 1) * 0.03, 1.0 + Math.sin(t * 15 + ph) * 0.08, -0.08);
            break;
        case 'think': set(aL, 0.5, 1.0, 0.08); set(aR, 0.95, 2.0, -0.1); break;
        case 'review': set(aL, 0.9, 1.3, 0.1); set(aR, 0.5, 1.0, -0.08 + Math.sin(t * 2 + ph) * 0.05); break;
        case 'blocked': set(aL, 2.3, 1.9, 0.15); set(aR, 2.3, 1.9, -0.15); break;
        case 'rest': set(aL, 0.25, 1.2, 0.05); set(aR, 0.25, 1.2, -0.05); break;
        case 'walk': {
            const s = Math.sin(t * 9);
            set(aL, -s * 0.5, 0.25 + Math.max(0, s) * 0.3, 0.05); set(aR, s * 0.5, 0.25 + Math.max(0, -s) * 0.3, -0.05);
            break;
        }
        case 'pingpong': set(aR, 1.0 + Math.sin(t * 7 + ph) * 0.45, 0.8, -0.1); set(aL, 0.35, 0.6, 0.15); break;
        case 'arcade': set(aL, 0.85 + Math.sin(t * 12) * 0.06, 0.9, 0.1); set(aR, 0.85 + Math.sin(t * 14) * 0.06, 0.9, -0.1); break;
        case 'foosball': set(aL, 0.95 + Math.sin(t * 9 + ph) * 0.12, 0.5, 0.1); set(aR, 0.95 + Math.sin(t * 9 + ph + 2) * 0.12, 0.5, -0.1); break;
        case 'pool': set(aR, 0.85 + Math.sin(t * 1.4 + ph) * 0.06, 1.05, -0.1); set(aL, 1.05, 0.35, 0.22); break;
        case 'dart': { const k = Math.max(0, Math.sin(t * 2.4 + ph)); set(aR, 1.3 + k * 0.9, 1.8 - k * 1.5, -0.1); set(aL, 0.25, 0.45, 0.1); break; }
        case 'shoot': set(aL, 2.3 + Math.sin(t * 3 + ph) * 0.5, 0.5, 0.15); set(aR, 2.3 + Math.sin(t * 3 + ph) * 0.5, 0.5, -0.15); break;
        case 'coffee': set(aR, 0.8, 2.1 + Math.sin(t * 1.2 + ph) * 0.08, -0.1); set(aL, 0.2, 0.4, 0.08); break;
        case 'chill': set(aL, 0.3, 1.1, 0.12); set(aR, 0.3, 1.1, -0.12); break;
        case 'eat': { // tay phải đưa thức ăn lên miệng, tay trái tì bàn
            const k = Math.max(0, Math.sin(t * 2.2 + ph));
            set(aL, 0.6, 1.0, 0.08); set(aR, 0.6 + k * 0.5, 1.1 + k * 1.0, -0.12);
            break;
        }
        case 'lift': { // tập tạ tay: co duỗi khuỷu luân phiên
            const k = (s) => (Math.sin(t * 3 + ph + s) * 0.5 + 0.5) * 1.9;
            set(aL, 0.15, 0.3 + k(0), 0.12); set(aR, 0.15, 0.3 + k(Math.PI), -0.12);
            break;
        }
        case 'stretch': { // giãn cơ / yoga: hai tay giơ cao, nghiêng người
            const s = Math.sin(t * 0.9 + ph) * 0.2;
            set(aL, 2.9, 0.1, 0.2 + s); set(aR, 2.9, 0.1, -0.2 + s);
            break;
        }
        default: set(aL, 0.05, 0.15, 0.05); set(aR, 0.05, 0.15, -0.05);
    }
}
