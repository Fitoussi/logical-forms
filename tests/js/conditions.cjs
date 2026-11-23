/** Shared PHP/browser comparison vectors and dependency/normalization contracts. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const esbuild = require( 'esbuild' );
const { fixturePath } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
esbuild.buildSync( { entryPoints: [ path.join( root, 'assets/js/_conditions.js' ) ], platform: 'node', format: 'cjs', bundle: true, outfile: fixturePath( '.cache/conditions/model.cjs' ) } );
const model = require( fixturePath( '.cache/conditions/model.cjs' ) );
const vectors = JSON.parse( fs.readFileSync( fixturePath( 'artifacts/conditions/vectors.json' ) ) );
const checks = [];

/** Fail when a PHP-produced expectation differs from the browser implementation. */
function assert( condition, message ) {
	if ( ! condition ) throw new Error( message );
	checks.push( message );
}

for ( const vector of vectors ) {
	assert( model.compareCondition( vector.value, vector.rule, vector.input ) === vector.expected, 'PHP/JS ' + JSON.stringify( vector ) );
}

const normalizations = JSON.parse( fs.readFileSync( fixturePath( 'artifacts/conditions/normalization.json' ) ) );
for ( const item of normalizations ) {
	assert( model.normalizeText( item.raw, item.mode ) === item.expected, 'Core normalization parity: ' + JSON.stringify( item ) );
}

const source = { label: 'Source', logic: model.emptyConditions(), inputs: { '': { type: 'text' } } };
const rules = [
	{ field: 1, input: '', operator: 'is', value: 'a' },
	{ field: 1, input: '', operator: 'is', value: 'b' },
];
const group = { enabled: true, action: 'show', relation: 'all', rules };
assert( ! model.matchConditions( group, { 1: 'a' }, { 1: source } ), 'All requires every rule' );
assert( model.matchConditions( { ...group, relation: 'any' }, { 1: 'b' }, { 1: source } ), 'Any accepts one rule' );
assert( ! model.matchConditions( { ...group, rules: [ { ...rules[0], operator: 'is_empty' } ] }, {}, { 1: source } ), 'An unavailable source cannot match emptiness' );
assert( model.conditionOrder( { 3: { ...source, logic: { ...group, rules: [ { ...rules[0], field: 9 } ] } }, 9: source } ).join() === '9,3', 'Dependencies precede targets regardless of numeric/visual order' );
let circular = false;
try { model.conditionOrder( { 1: { ...source, logic: { ...group, rules: [ rules[0] ] } } } ); } catch { circular = true; }
assert( circular, 'Self-dependencies fail rather than loop' );
assert( model.normalizeText( '  a\n b %20 ', 'text' ) === 'a b', 'Text comparison mirrors whitespace/percent normalization' );
assert( model.normalizeText( ' <b>A</b>\nB ', 'textarea' ) === 'A\nB', 'Paragraph comparison retains newlines while stripping markup' );
assert( model.decimal( '-000.5000' ) === '-0.5' && model.decimal( '1e3' ) === null, 'Exact decimal normalization rejects exponent syntax' );
const pageGraph = {
	2: { ...source, page_id: 8, group_id: 6 },
	6: { ...source, page_id: 8 },
	8: { ...source, logic: { ...group, rules: [ rules[0] ] } },
	1: source,
};
assert( model.conditionOrder( pageGraph ).join() === '1,8,6,2', 'Page and Section dependencies precede their children' );
assert( model.conditionOrder( { 1: source, 8: { ...source, page_id: 0 } } ).join() === '1,8', 'A boundary has no implicit self dependency' );
let pageCycle = false;
try { model.conditionOrder( { 2: { ...source, page_id: 8 }, 8: { ...source, logic: { ...group, rules: [ { ...rules[0], field: 2 } ] } } } ); } catch { pageCycle = true; }
assert( pageCycle, 'Page-dependent circular sources fail safely' );
fs.writeFileSync( fixturePath( 'artifacts/conditions/javascript.json' ), JSON.stringify( checks, null, 2 ) );
console.log( checks.length + ' conditional JavaScript parity checks passed.' );
