import { cleanQrisString, parseEmvcoQris } from './emvco-parser.js';
import { t } from '../ui/i18n.js';

function createCanvasWithSource(source, sx, sy, sw, sh, targetWidth, targetHeight, padding = 0) {
    const canvas = document.createElement('canvas');
    canvas.width = targetWidth + padding * 2;
    canvas.height = targetHeight + padding * 2;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    const isDownscaling = targetWidth < sw || targetHeight < sh;
    ctx.imageSmoothingEnabled = isDownscaling;
    if (isDownscaling && 'imageSmoothingQuality' in ctx) {
        ctx.imageSmoothingQuality = 'high';
    }
    ctx.drawImage(source, sx, sy, sw, sh, padding, padding, targetWidth, targetHeight);
    return { canvas, ctx };
}

function computeOtsuThreshold(grayBuffer) {
    const hist = new Uint32Array(256);
    for (let i = 0; i < grayBuffer.length; i += 1) {
        hist[grayBuffer[i]] += 1;
    }

    const total = grayBuffer.length;
    let sum = 0;
    for (let t = 0; t < 256; t += 1) {
        sum += t * hist[t];
    }

    let sumB = 0;
    let wB = 0;
    let maxVar = -1;
    let bestThreshold = 128;

    for (let level = 0; level < 256; level += 1) {
        wB += hist[level];
        if (wB === 0) {
            continue;
        }
        const wF = total - wB;
        if (wF === 0) {
            break;
        }
        sumB += level * hist[level];
        const mB = sumB / wB;
        const mF = (sum - sumB) / wF;
        const betweenVar = wB * wF * (mB - mF) * (mB - mF);
        if (betweenVar > maxVar) {
            maxVar = betweenVar;
            bestThreshold = level;
        }
    }
    return bestThreshold;
}

function binarizeImageData(imageData) {
    const { data } = imageData;
    const pixelCount = data.length / 4;
    const gray = new Uint8Array(pixelCount);

    // Composite alpha over white background before computing luminance.
    for (let i = 0, p = 0; i < data.length; i += 4, p += 1) {
        const alpha = data[i + 3] / 255;
        const r = data[i] * alpha + 255 * (1 - alpha);
        const g = data[i + 1] * alpha + 255 * (1 - alpha);
        const b = data[i + 2] * alpha + 255 * (1 - alpha);
        gray[p] = Math.round(0.299 * r + 0.587 * g + 0.114 * b);
    }

    const threshold = computeOtsuThreshold(gray);
    const output = new Uint8ClampedArray(data.length);
    for (let k = 0, idx = 0; k < pixelCount; k += 1, idx += 4) {
        const bw = gray[k] <= threshold ? 0 : 255;
        output[idx] = bw;
        output[idx + 1] = bw;
        output[idx + 2] = bw;
        output[idx + 3] = 255;
    }
    imageData.data.set(output);
    return imageData;
}

function runJsQrOnCanvas(canvas, ctx, inversionMode = 'dontInvert') {
    if (typeof window === 'undefined' || typeof window.jsQR !== 'function') {
        return null;
    }
    const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const decoded = window.jsQR(imgData.data, canvas.width, canvas.height, {
        inversionAttempts: inversionMode,
    });
    return decoded && decoded.data ? decoded.data : null;
}

function loadImageElementFromFile(file) {
    return new Promise((resolve, reject) => {
        const fallbackImgLoad = () => {
            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => {
                resolve({
                    source: img,
                    width: img.naturalWidth || img.width,
                    height: img.naturalHeight || img.height,
                    cleanup: () => URL.revokeObjectURL(url),
                });
            };
            img.onerror = () => {
                URL.revokeObjectURL(url);
                reject(new Error(t('qris.image_load_failed', 'Could not load selected image file.')));
            };
            img.src = url;
        };

        if (typeof createImageBitmap === 'function') {
            createImageBitmap(file)
                .then((bitmap) => {
                    resolve({
                        source: bitmap,
                        width: bitmap.width,
                        height: bitmap.height,
                        cleanup: () => {
                            if (typeof bitmap.close === 'function') {
                                bitmap.close();
                            }
                        },
                    });
                })
                .catch(fallbackImgLoad);
            return;
        }
        fallbackImgLoad();
    });
}

async function decodeWithBarcodeDetector(target) {
    if (typeof window === 'undefined' || typeof window.BarcodeDetector !== 'function') {
        return null;
    }
    try {
        const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        const codes = await detector.detect(target);
        return codes && codes.length > 0 && codes[0].rawValue ? codes[0].rawValue : null;
    } catch {
        return null;
    }
}

function buildResult(rawText, method) {
    const cleaned = cleanQrisString(rawText);
    return {
        rawText: cleaned,
        method,
        parsed: parseEmvcoQris(cleaned),
    };
}

export async function decodeQrFromFile(file) {
    if (!file) {
        throw new Error(t('qris.no_image_selected', 'No image file selected.'));
    }

    const loaded = await loadImageElementFromFile(file);
    try {
        const { width: natW, height: natH, source } = loaded;
        if (!natW || !natH) {
            throw new Error(t('qris.image_dimensions_unreadable', 'Image dimensions could not be read.'));
        }

        const nativeRaw = await decodeWithBarcodeDetector(source);
        if (nativeRaw) {
            return buildResult(nativeRaw, 'BarcodeDetector');
        }

        const maxSide = 1200;
        const scale = Math.min(1, maxSide / Math.max(natW, natH));
        const scaledW = Math.max(64, Math.round(natW * scale));
        const scaledH = Math.max(64, Math.round(natH * scale));
        const pad = 40;

        const pass1 = createCanvasWithSource(source, 0, 0, natW, natH, scaledW, scaledH, pad);

        const nativePadded = await decodeWithBarcodeDetector(pass1.canvas);
        if (nativePadded) {
            return buildResult(nativePadded, 'BarcodeDetector (padded)');
        }

        const rawPass1 = runJsQrOnCanvas(pass1.canvas, pass1.ctx, 'attemptBoth');
        if (rawPass1) {
            return buildResult(rawPass1, 'jsQR Pass 1 (original + quiet-zone)');
        }

        const pass2Data = binarizeImageData(pass1.ctx.getImageData(0, 0, pass1.canvas.width, pass1.canvas.height));
        pass1.ctx.putImageData(pass2Data, 0, 0);
        const rawPass2 = runJsQrOnCanvas(pass1.canvas, pass1.ctx, 'attemptBoth');
        if (rawPass2) {
            return buildResult(rawPass2, 'jsQR Pass 2 (high-contrast binarized)');
        }

        const cropSide = Math.max(64, Math.round(Math.min(natW, natH) * 0.68));
        const targetCropSide = Math.min(900, Math.max(360, cropSide));
        const cropBoxes = [
            {
                label: 'center-crop',
                sx: Math.max(0, Math.round((natW - cropSide) / 2)),
                sy: Math.max(0, Math.round((natH - cropSide) / 2)),
                side: cropSide,
            },
        ];

        if (natH > natW * 1.15) {
            const posterSide = Math.max(64, Math.round(natW * 0.72));
            const lowerY = Math.min(Math.max(0, natH - posterSide), Math.round(natH * 0.56 - posterSide / 2));
            cropBoxes.push({
                label: 'poster-lower-crop',
                sx: Math.max(0, Math.round((natW - posterSide) / 2)),
                sy: Math.max(0, lowerY),
                side: posterSide,
            });
        }

        for (const box of cropBoxes) {
            const pass3 = createCanvasWithSource(source, box.sx, box.sy, box.side, box.side, targetCropSide, targetCropSide, pad);
            const rawPass3 = runJsQrOnCanvas(pass3.canvas, pass3.ctx, 'attemptBoth');
            if (rawPass3) {
                return buildResult(rawPass3, `jsQR Pass 3 (${box.label})`);
            }

            const pass3Bin = binarizeImageData(pass3.ctx.getImageData(0, 0, pass3.canvas.width, pass3.canvas.height));
            pass3.ctx.putImageData(pass3Bin, 0, 0);
            const rawPass3Bin = runJsQrOnCanvas(pass3.canvas, pass3.ctx, 'attemptBoth');
            if (rawPass3Bin) {
                return buildResult(rawPass3Bin, `jsQR Pass 3 (${box.label} binarized)`);
            }
        }

        throw new Error(
            t('qris.unreadable_qr', 'Could not detect a readable QR code in this image. Try cropping closer to the QR square or paste the EMVCo QRIS string directly.')
        );
    } finally {
        if (typeof loaded.cleanup === 'function') {
            loaded.cleanup();
        }
    }
}
