/**
 * Generator QR Code SVG mandiri (offline, tanpa CDN) untuk Kode Booking E-Pasien & Struk APM.
 * Mendukung ISO/IEC 18004 Model 2 Byte Mode (Version 1-4, ECC Level M).
 */
window.SimrsQr = (() => {
    const VERSIONS = [
        null,
        { size: 21, dataCap: 14, ecLen: 10, align: [] },
        { size: 25, dataCap: 26, ecLen: 16, align: [6, 18] },
        { size: 29, dataCap: 42, ecLen: 26, align: [6, 22] },
        { size: 33, dataCap: 62, ecLen: 18, blocks: 2, align: [6, 26] },
    ];

    const GF_EXP = new Uint8Array(512);
    const GF_LOG = new Uint8Array(256);
    (() => {
        let x = 1;
        for (let i = 0; i < 255; i++) {
            GF_EXP[i] = x;
            GF_LOG[x] = i;
            x <<= 1;
            if (x & 0x100) x ^= 0x11d;
        }
        for (let i = 255; i < 512; i++) GF_EXP[i] = GF_EXP[i - 255];
    })();

    function gfMul(a, b) {
        return a === 0 || b === 0 ? 0 : GF_EXP[GF_LOG[a] + GF_LOG[b]];
    }

    function rsGenPoly(ecLen) {
        let poly = [1];
        for (let i = 0; i < ecLen; i++) {
            const next = new Array(poly.length + 1).fill(0);
            for (let j = 0; j < poly.length; j++) {
                next[j] ^= poly[j];
                next[j + 1] ^= gfMul(poly[j], GF_EXP[i]);
            }
            poly = next;
        }
        return poly;
    }

    function rsEncode(data, ecLen) {
        const gen = rsGenPoly(ecLen);
        const res = new Array(data.length + ecLen).fill(0);
        for (let i = 0; i < data.length; i++) res[i] = data[i];
        for (let i = 0; i < data.length; i++) {
            const coef = res[i];
            if (coef !== 0) {
                for (let j = 0; j < gen.length; j++) {
                    res[i + j] ^= gfMul(gen[j], coef);
                }
            }
        }
        return res.slice(data.length);
    }

    function pickVersion(byteLen) {
        for (let v = 1; v <= 4; v++) {
            if (byteLen + 2 <= VERSIONS[v].dataCap) return v;
        }
        return 4;
    }

    function buildMatrix(text) {
        const bytes = Array.from(new TextEncoder().encode(String(text)));
        const v = pickVersion(bytes.length);
        const spec = VERSIONS[v];
        const size = spec.size;

        const grid = Array.from({ length: size }, () => new Array(size).fill(null));
        const reserved = Array.from({ length: size }, () => new Array(size).fill(false));

        function setMod(r, c, val, isFunc = true) {
            if (r >= 0 && r < size && c >= 0 && c < size) {
                grid[r][c] = val ? 1 : 0;
                if (isFunc) reserved[r][c] = true;
            }
        }

        function drawFinder(top, left) {
            for (let r = -1; r <= 7; r++) {
                for (let c = -1; c <= 7; c++) {
                    const rr = top + r, cc = left + c;
                    if (rr < 0 || rr >= size || cc < 0 || cc >= size) continue;
                    const inOuter = r >= 0 && r <= 6 && c >= 0 && c <= 6;
                    const onBorder = r === 0 || r === 6 || c === 0 || c === 6;
                    const inInner = r >= 2 && r <= 4 && c >= 2 && c <= 4;
                    setMod(rr, cc, inOuter && (onBorder || inInner), true);
                }
            }
        }

        drawFinder(0, 0);
        drawFinder(0, size - 7);
        drawFinder(size - 7, 0);

        for (let i = 8; i < size - 8; i++) {
            setMod(6, i, i % 2 === 0, true);
            setMod(i, 6, i % 2 === 0, true);
        }
        setMod(size - 8, 8, true, true);

        if (spec.align.length === 2) {
            const c = spec.align[1];
            for (let dr = -2; dr <= 2; dr++) {
                for (let dc = -2; dc <= 2; dc++) {
                    const dark = Math.max(Math.abs(dr), Math.abs(dc)) !== 1;
                    setMod(c + dr, c + dc, dark, true);
                }
            }
        }

        // Reserve format info
        for (let i = 0; i < 9; i++) {
            if (!reserved[8][i]) reserved[8][i] = true;
            if (!reserved[i][8]) reserved[i][8] = true;
        }
        for (let i = size - 8; i < size; i++) {
            reserved[8][i] = true;
            reserved[i][8] = true;
        }

        // Bitstream (Byte mode = 0100, 8-bit count)
        const bits = [];
        const pushBits = (val, len) => {
            for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1);
        };
        const maxPayload = spec.dataCap;
        const payload = bytes.slice(0, maxPayload - 2);
        pushBits(0b0100, 4);
        pushBits(payload.length, 8);
        payload.forEach((b) => pushBits(b, 8));
        pushBits(0, Math.min(4, maxPayload * 8 - bits.length));
        while (bits.length % 8 !== 0) bits.push(0);

        const dataCW = [];
        for (let i = 0; i < bits.length; i += 8) {
            let b = 0;
            for (let k = 0; k < 8; k++) b = (b << 1) | bits[i + k];
            dataCW.push(b);
        }
        const pads = [0xec, 0x11];
        let pIdx = 0;
        while (dataCW.length < maxPayload) {
            dataCW.push(pads[pIdx % 2]);
            pIdx++;
        }

        let finalCW = [];
        if (spec.blocks === 2) {
            const half = maxPayload / 2;
            const b1 = dataCW.slice(0, half);
            const b2 = dataCW.slice(half);
            const e1 = rsEncode(b1, spec.ecLen);
            const e2 = rsEncode(b2, spec.ecLen);
            for (let i = 0; i < half; i++) { finalCW.push(b1[i], b2[i]); }
            for (let i = 0; i < spec.ecLen; i++) { finalCW.push(e1[i], e2[i]); }
        } else {
            const ec = rsEncode(dataCW, spec.ecLen);
            finalCW = dataCW.concat(ec);
        }

        const allBits = [];
        finalCW.forEach((cw) => {
            for (let i = 7; i >= 0; i--) allBits.push((cw >> i) & 1);
        });

        let bitIdx = 0;
        let dirUp = true;
        for (let col = size - 1; col > 0; col -= 2) {
            if (col === 6) col--;
            for (let step = 0; step < size; step++) {
                const row = dirUp ? size - 1 - step : step;
                for (let dx = 0; dx < 2; dx++) {
                    const cc = col - dx;
                    if (!reserved[row][cc]) {
                        const bit = bitIdx < allBits.length ? allBits[bitIdx++] : 0;
                        const masked = ((row + cc) % 2 === 0) ? (bit ^ 1) : bit;
                        grid[row][cc] = masked;
                    }
                }
            }
            dirUp = !dirUp;
        }

        // Format info for ECC M (00) + Mask 0 (000) => 00000 -> BCH = 101010000010010
        const fmt = 0b101010000010010;
        for (let i = 0; i <= 5; i++) setMod(8, i, (fmt >> (14 - i)) & 1, true);
        setMod(8, 7, (fmt >> 8) & 1, true);
        setMod(8, 8, (fmt >> 7) & 1, true);
        setMod(7, 8, (fmt >> 6) & 1, true);
        for (let i = 0; i <= 5; i++) setMod(5 - i, 8, (fmt >> i) & 1, true);

        for (let i = 0; i < 7; i++) setMod(size - 1 - i, 8, (fmt >> (14 - i)) & 1, true);
        for (let i = 0; i < 8; i++) setMod(8, size - 8 + i, (fmt >> (7 - i)) & 1, true);

        return grid;
    }

    function toSvg(text, pxSize = 180) {
        const grid = buildMatrix(text);
        const n = grid.length;
        const quiet = 2;
        const total = n + quiet * 2;
        let rects = '';
        for (let r = 0; r < n; r++) {
            for (let c = 0; c < n; c++) {
                if (grid[r][c] === 1) {
                    rects += `<rect x="${c + quiet}" y="${r + quiet}" width="1" height="1" fill="#0f172a"/>`;
                }
            }
        }
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${total} ${total}" width="${pxSize}" height="${pxSize}" shape-rendering="crispEdges"><rect width="${total}" height="${total}" fill="#ffffff"/>${rects}</svg>`;
    }

    return { toSvg };
})();
