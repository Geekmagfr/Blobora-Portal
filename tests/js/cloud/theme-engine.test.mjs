import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { DEFAULT, STORAGE_KEY, THEMES, resolve, mount } = require('../../../public/assets/cloud/launcher-prototype/theme-engine.js');
const HORIZON = 'blobora-horizon';

function fixture(initial = {}, options = {}) {
  const values = new Map(Object.entries(initial));
  const buttons = [...THEMES, ...THEMES].map(({id}) => ({
    dataset: {interfaceThemeChoice: id}, attrs: {},
    setAttribute(key, value) { this.attrs[key] = value; },
    addEventListener(name, fn) { this[name] = fn; }
  }));
  const body = {dataset: {}, widget: {instanceId:'speed-42', speed: 73}};
  const dashboard = {get clientWidth() {return body.dataset.interfaceTheme === HORIZON ? 480 : 700;}, scrollLeft: 700,
    scrollTo({left}) { this.scrollLeft = left; }};
  const storage = () => ({getItem: key => values.get(key), setItem: (key,value) => values.set(key,value)});
  const engine = mount({body, buttons, dashboard, storage, ...options});
  return {values, body, buttons, dashboard, engine};
}

test('Origin for new, invalid and unavailable themes', () => {
  for (const id of [null, undefined, 'unknown', '__proto__', '<script>', 1]) assert.equal(resolve(id), DEFAULT);
  assert.equal(resolve(HORIZON, false), DEFAULT);
  assert.equal(fixture().engine.current(), DEFAULT);
  assert.equal(fixture({[STORAGE_KEY]:HORIZON}, {horizonAvailable:false}).buttons[1].disabled, true);
});

test('theme changes only presentation and saves a single namespaced preference', () => {
  const key = 'blobora.launcher.dashboardLayout';
  const f = fixture({[key]:'{"pages":[1,2]}', 'blobora.launcher.preferences':'{"language":"en"}'});
  const widget = f.body.widget;
  f.buttons[1].click();
  assert.equal(f.engine.current(), HORIZON);
  assert.equal(f.body.dataset.interfaceTheme, HORIZON);
  assert.equal(f.dashboard.scrollLeft, 480);
  assert.equal(f.body.widget, widget);
  assert.equal(widget.speed, 73);
  assert.deepEqual(f.buttons.map(b => b.attrs['aria-pressed']), ['false','true','false','true']);
  assert.equal(f.values.get(STORAGE_KEY), HORIZON);
  assert.equal(f.values.get(key), '{"pages":[1,2]}');
  assert.equal(f.values.get('blobora.launcher.preferences'), '{"language":"en"}');
  f.buttons[2].click();
  assert.equal(f.engine.current(), DEFAULT);
  assert.equal(f.dashboard.scrollLeft, 700);
  assert.equal(f.values.get(STORAGE_KEY), DEFAULT);
});

test('saved Horizon restores, invalid storage falls back, missing storage permits switching', () => {
  assert.equal(fixture({[STORAGE_KEY]:HORIZON}).engine.current(), HORIZON);
  assert.equal(fixture({[STORAGE_KEY]:'bad'}).engine.current(), DEFAULT);
  const f = fixture({}, {storage: () => { throw Error('denied'); }});
  assert.equal(f.engine.current(), DEFAULT);
  assert.equal(f.engine.select(HORIZON), HORIZON);
});

test('isolated widget showcase always remains Origin without writing storage', () => {
  const f = fixture({[STORAGE_KEY]:HORIZON}, {isolated:true});
  assert.equal(f.engine.current(), DEFAULT);
  assert.equal(f.engine.select(HORIZON), DEFAULT);
  assert.equal(f.values.get(STORAGE_KEY), HORIZON);
});
