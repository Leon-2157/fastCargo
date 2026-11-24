import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import maplibregl from 'maplibre-gl';
import { validateStyleMin } from '@maplibre/maplibre-gl-style-spec';
import { createGlobeMap, setMapDimensionMode } from '../../resources/js/maps/globe-core.js';
import { buildVectorMapStyle, toggleSatelliteBasemap } from '../../resources/js/maps/map-style-vector.js';
import {
    FLAT_NORTH_LAT,
    FLAT_SOUTH_LAT,
    MAX_OPERATIONAL_ZOOM,
    computeFlatMinZoom,
    computeGlobeMinZoom,
    constrainCamera,
    latToMercatorY,
    mercatorYToLat,
    syncZoomButtons,
} from '../../resources/js/maps/map-viewport-bounds.js';
import { attachQuaternionOrbit } from '../../resources/js/maps/globe-quaternion-orbit.js';
import { attachSonarPing } from '../../resources/js/maps/vehicle-markers.js';

test('2D computeFlatMinZoom guarantees zero black void across all viewport aspect ratios', () => {
    const usableY = latToMercatorY(FLAT_SOUTH_LAT) - latToMercatorY(FLAT_NORTH_LAT);
    const viewports = [
        [1920, 600],
        [1120, 480],
        [768, 420],
        [375, 300],
        [360, 640],
    ];

    for (const [width, height] of viewports) {
        const minZoom = computeFlatMinZoom(width, height);
        const worldPx = 512 * (2 ** minZoom);
        assert.ok(worldPx >= width, `world width ${worldPx} must cover viewport width ${width}`);
        assert.ok(worldPx * usableY >= height, `usable height ${worldPx * usableY} must cover viewport height ${height}`);
        assert.ok(minZoom <= MAX_OPERATIONAL_ZOOM);
    }
});

test('2D constrainCamera clamps zoom to [minZoom, 17.5], cuts Antarctica below -60, and prevents Pacific wrap', () => {
    const width = 1120;
    const height = 480;
    const zoomedOut = constrainCamera({ center: [106.8, -6.1], zoom: 0, flat: true, width, height });
    assert.equal(zoomedOut.zoom, computeFlatMinZoom(width, height));

    const zoomedIn = constrainCamera({ center: [106.8, -6.1], zoom: 22, flat: true, width, height });
    assert.equal(zoomedIn.zoom, 18.5);

    const southAttempt = constrainCamera({ center: [106.8, -82], zoom: 4, flat: true, width, height });
    const worldPx = 512 * (2 ** southAttempt.zoom);
    const bottomEdgeY = latToMercatorY(southAttempt.center[1]) + height / (2 * worldPx);
    assert.ok(mercatorYToLat(bottomEdgeY) >= FLAT_SOUTH_LAT - 0.05, 'bottom edge must never expose Antarctica below -60');

    const northAttempt = constrainCamera({ center: [106.8, 84], zoom: 4, flat: true, width, height });
    const topEdgeY = latToMercatorY(northAttempt.center[1]) - height / (2 * worldPx);
    assert.ok(mercatorYToLat(topEdgeY) <= FLAT_NORTH_LAT + 0.05, 'top edge must never exceed +78');

    const eastOverflow = constrainCamera({ center: [195, 0], zoom: 4, flat: true, width, height });
    assert.ok(eastOverflow.center[0] > 150 && eastOverflow.center[0] < 180, 'dragging past +180 must clamp on east edge without wrapping to -165');
});

test('3D computeGlobeMinZoom stays proportional within [1.8, 2.25] and wraps 360 orbit', () => {
    for (const [w, h] of [[360, 300], [1120, 480], [1440, 620]]) {
        const minZ = computeGlobeMinZoom(w, h);
        assert.ok(minZ >= 1.8 && minZ <= 2.25, `3D minZoom ${minZ} outside [1.8, 2.25]`);
    }
    const clamped3d = constrainCamera({ center: [190, 12], zoom: 0.2, flat: false, width: 1120, height: 480 });
    assert.ok(clamped3d.zoom >= 1.8 && clamped3d.zoom <= 2.25);
    assert.equal(Math.round(clamped3d.center[0]), -170);
    assert.equal(constrainCamera({ center: [109, 4], zoom: 21, flat: false, width: 1120, height: 480 }).zoom, 18.5);
});

test('syncZoomButtons disables zoom-out at minZoom and zoom-in at maxZoom', () => {
    const zoomIn = { disabled: false, attrs: {}, setAttribute(k, v) { this.attrs[k] = v; } };
    const zoomOut = { disabled: false, attrs: {}, setAttribute(k, v) { this.attrs[k] = v; } };
    const container = {
        querySelector: (sel) => (sel === '.maplibregl-ctrl-zoom-in' ? zoomIn : zoomOut),
    };

    syncZoomButtons(container, 1.15, 1.15, 18.5);
    assert.equal(zoomOut.disabled, true);
    assert.equal(zoomOut.attrs['aria-disabled'], 'true');
    assert.equal(zoomIn.disabled, false);

    syncZoomButtons(container, 18.5, 1.15, 18.5);
    assert.equal(zoomIn.disabled, true);
    assert.equal(zoomIn.attrs['aria-disabled'], 'true');
    assert.equal(zoomOut.disabled, false);
});

test('attachQuaternionOrbit pans on two-finger swipe and zooms toward cursor on pinch in 2D mode', () => {
    let wheelHandler;
    const panned = [];
    const zoomed = [];
    let firedPan = 0;
    globalThis.window ??= { addEventListener() {} };

    const canvasContainer = {
        addEventListener(type, fn) { if (type === 'wheel') wheelHandler = fn; },
        getBoundingClientRect: () => ({ left: 0, top: 0, width: 800, height: 480 }),
    };
    const map = {
        getCanvasContainer: () => canvasContainer,
        getCanvas: () => ({}),
        getCenter: () => ({ lng: 106.8, lat: -6.1 }),
        getBearing: () => 0,
        getZoom: () => 5,
        unproject: ([x, y]) => ({ lng: 100 + x * 0.01, lat: -5 + y * 0.01 }),
        panBy: (delta) => panned.push(delta),
        zoomTo: (z, opts) => zoomed.push({ z, opts }),
        setZoom: (z) => zoomed.push({ z }),
        fire: (ev) => { if (ev === 'fc-user-pan') firedPan += 1; },
        on() {},
        once() {},
        dragPan: { enable() {}, disable() {} },
        scrollZoom: { enable() {}, disable() {} },
    };

    const setMode = attachQuaternionOrbit(map);
    setMode(false);

    wheelHandler({ deltaMode: 0, deltaX: 24, deltaY: -18, ctrlKey: false, metaKey: false, preventDefault() {}, stopImmediatePropagation() {} });
    assert.deepEqual(panned, [[24, -18]]);
    assert.equal(firedPan, 1);
    assert.equal(zoomed.length, 0);

    wheelHandler({ deltaMode: 0, deltaX: 0, deltaY: -50, clientX: 200, clientY: 150, ctrlKey: true, metaKey: false, preventDefault() {}, stopImmediatePropagation() {} });
    assert.equal(zoomed.length, 1);
    assert.ok(zoomed[0].z > 5);
    assert.ok(zoomed[0].opts?.around);
});

test('attachSonarPing keeps MapLibre marker root free of vessel-sonar-ping transform class', () => {
    const children = [];
    const classes = new Set(['vessel-sonar-ping']);
    const prevDoc = globalThis.document;
    globalThis.document = {
        createElement: (tag) => ({ tag, className: '', attrs: {}, setAttribute(k, v) { this.attrs[k] = v; } }),
    };
    try {
        const root = {
            firstChild: null,
            classList: { remove: (c) => classes.delete(c), contains: (c) => classes.has(c) },
            querySelector: (sel) => (sel === '.vessel-sonar-ping' ? children.find((el) => el.className === 'vessel-sonar-ping') || null : null),
            insertBefore: (el) => { children.unshift(el); root.firstChild = el; },
        };
        const marker = { getElement: () => root };
        attachSonarPing(marker);
        attachSonarPing(marker);
        assert.equal(root.classList.contains('vessel-sonar-ping'), false);
        assert.equal(children.length, 1);
        assert.equal(children[0].className, 'vessel-sonar-ping');
    } finally {
        globalThis.document = prevDoc;
    }
});

test('country-geofence-layer filters Antarctica, ocean micro-islands, and avoids duplicate country text over Google Hybrid', () => {
    const src = fs.readFileSync(new URL('../../resources/js/maps/country-geofence-layer.js', import.meta.url), 'utf8');
    assert.match(src, /\['==', \['get', 'iso_a2'\], 'AQ'\], false/);
    assert.match(src, /filter: \['step', \['zoom'\], visibleByRank\(95, 130\), 3\.5, visibleByRank\(140\), 5\.5, visibleByRank\(190\), 7\.5, visibleByRank\(250\)\]/);
    assert.doesNotMatch(src, /'text-field'/);
});

test('Google Hybrid is the default basemap with lazy Roadmap toggle and 4 parallel HiDPI shards', () => {
    const style = buildVectorMapStyle('id');
    assert.deepEqual(validateStyleMin(style), []);
    const { sources, layers, projection } = style;
    assert.deepEqual(projection, { type: 'mercator' });
    assert.equal(sources['fc-google-hybrid'].tiles.length, 4);
    assert.ok(sources['fc-google-hybrid'].tiles.every((u) => u.includes('lyrs=y') && u.includes('hl=id') && u.includes('scale=2')));
    assert.ok(!sources['fc-google-roadmap']);
    const map = {
        getSource: (id) => sources[id], getLayer: (id) => layers.find((l) => l.id === id),
        getStyle: () => ({ layers }),
        addSource(id, source) { assert.ok(!sources[id]); sources[id] = source; },
        addLayer(layer, before) {
            const idx = before ? layers.findIndex((l) => l.id === before) : -1;
            if (idx >= 0) layers.splice(idx, 0, layer);
            else layers.push(layer);
        },
        setLayoutProperty(id, property, value) { (this.getLayer(id).layout ??= {})[property] = value; },
    };
    toggleSatelliteBasemap(map, false);
    assert.ok(sources['fc-google-roadmap'].tiles.every((u) => u.includes('lyrs=m') && u.includes('scale=2')));
    assert.equal(map.getLayer('fc-google-roadmap').layout.visibility, 'visible');
    assert.equal(map.getLayer('fc-google-hybrid').layout.visibility, 'none');

    toggleSatelliteBasemap(map, true);
    assert.equal(map.getLayer('fc-google-hybrid').layout.visibility, 'visible');
    assert.equal(map.getLayer('fc-google-roadmap').layout.visibility, 'none');
});

test('operational factory locks flat Google camera (maxZoom 18.5, cache 512) and keeps landing globe intact', (t) => {
    const previous = globalThis.document;
    const previousWindow = globalThis.window;
    globalThis.window = {};
    globalThis.document = { documentElement: { lang: 'en' } };
    t.after(() => { globalThis.document = previous; globalThis.window = previousWindow; });
    const viewport = { id: 'customerCockpitMap', clientWidth: 800, clientHeight: 480 };
    t.mock.method(maplibregl, 'Map', function (options) {
        return { options, getCanvasContainer: () => new EventTarget(), getCenter: () => ({ lng: 100, lat: 0 }),
            getZoom: () => 5, dragPan: { enable() {} }, scrollZoom: { disable() {} }, touchZoomRotate: { disableRotation() {} }, on() {}, once() {} };
    });
    const map = createGlobeMap(viewport, { hideControls: true, pitch: 40 });
    const o = map.options;
    assert.deepEqual([o.style.projection.type, o.pitch, o.maxPitch, o.bearing, o.fadeDuration, o.maxTileCacheSize],
        ['mercator', 0, 0, 0, 0, 512]);
    assert.deepEqual([o.dragRotate, o.touchPitch, o.renderWorldCopies], [false, false, false]);
    assert.equal(o.transformConstrain({ lng: 0, lat: 85 }, 20).zoom, 18.5);
    setMapDimensionMode(map, viewport, '3d');
    for (const [id, interactive] of [['landingGlobeMap', true], ['ambient', false]]) {
        const ambient = createGlobeMap({ id }, { interactive, hideControls: true, disableSwitcher: true, disableStarfield: true, disableTrackpadPan: true });
        assert.ok(Object.values(ambient.options.style.sources).some((source) => source.type === 'raster'));
        assert.equal(ambient.options.interactive, interactive);
    }
});
