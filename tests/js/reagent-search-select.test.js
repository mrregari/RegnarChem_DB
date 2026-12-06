import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeSearch, matchesSearch } from '../../resources/js/reagent-search-select.js';

test('Russian case and yo/e variants', () => {
    assert.equal(normalizeSearch('  ЁЛКА  '), 'елка');
    assert.ok(matchesSearch('Раствор Лёгкий', 'легкий'));
});
test('English and upstream identifiers', () => {
    assert.ok(matchesSearch('Бикаридин Bicaridine Medicine', 'BICARIDINE'));
    assert.ok(matchesSearch('SpaceCola', 'space cola'));
    assert.ok(matchesSearch('SpaceCola', 'spacecola'));
});
test('multiple terms, independent of order', () => {
    assert.ok(matchesSearch('Бикаридин Medicine vanilla', 'vanilla бикар'));
    assert.ok(!matchesSearch('Бикаридин Medicine vanilla', 'vanilla unknown'));
});
test('empty and unmatched searches', () => {
    assert.ok(matchesSearch('Kelotane', '  '));
    assert.ok(!matchesSearch('Kelotane', 'Water'));
});


test('ordinary select options search labels and identifiers', () => {
    assert.ok(matchesSearch('Prototype ID prototype_id:asc', 'prototype id'));
    assert.ok(matchesSearch('Armor Outer armor_outer', 'armorouter'));
    assert.ok(matchesSearch('All categories', 'categories all'));
    assert.ok(!matchesSearch('Ascending asc', 'descending'));
});
