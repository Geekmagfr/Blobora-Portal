import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { DEFAULT, STORAGE_KEY, THEMES, resolve, mount } = require('../../../public/assets/cloud/launcher-prototype/theme-engine.js');
const HORIZON = 'blobora-horizon';
const ids = ['blobora-origin', 'blobora-horizon', 'blobora-pulse', 'blobora-heritage', 'blobora-touring', 'blobora-vision'];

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
  assert.deepEqual(THEMES.map(theme=>theme.id), ids);
  for (const id of ids.slice(1)) assert.equal(resolve(id, []), DEFAULT);
  assert.equal(resolve('blobora-pulse', ['blobora-pulse']), 'blobora-pulse');
  assert.equal(fixture().engine.current(), DEFAULT);
  assert.equal(fixture({[STORAGE_KEY]:HORIZON}, {availableThemeIds:[]}).buttons[1].disabled, true);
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
  assert.deepEqual(f.buttons.filter(b => b.attrs['aria-pressed']==='true').map(b=>b.dataset.interfaceThemeChoice), [HORIZON,HORIZON]);
  assert.equal(f.values.get(STORAGE_KEY), HORIZON);
  assert.equal(f.values.get(key), '{"pages":[1,2]}');
  assert.equal(f.values.get('blobora.launcher.preferences'), '{"language":"en"}');
  f.buttons[THEMES.length].click();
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

test('every theme retains a single selection, storage, and the same widget instance', () => {
  const f = fixture();
  const widget = f.body.widget;
  for (const id of ids) {
    f.buttons.find(b=>b.dataset.interfaceThemeChoice===id).click();
    assert.equal(f.engine.current(), id);
    assert.equal(f.values.get(STORAGE_KEY), id);
    assert.equal(f.body.widget, widget);
    assert.deepEqual(f.buttons.filter(b=>b.attrs['aria-pressed']==='true').map(b=>b.dataset.interfaceThemeChoice), [id,id]);
    assert.equal(fixture({[STORAGE_KEY]:id}).engine.current(),id);
  }
});

test('each missing style is disabled independently, not all alternatives', () => {
  const availableThemeIds = ['blobora-pulse','blobora-vision'];
  const f = fixture({[STORAGE_KEY]:'blobora-heritage'}, {availableThemeIds});
  assert.equal(f.engine.current(), DEFAULT);
  for (const button of f.buttons) {
    const id = button.dataset.interfaceThemeChoice;
    assert.equal(button.disabled, id!==DEFAULT && !availableThemeIds.includes(id));
  }
  assert.equal(f.engine.select('blobora-pulse'),'blobora-pulse');
  assert.equal(f.engine.select('blobora-heritage'),DEFAULT);
});
