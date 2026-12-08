// Offline DOM test: node tests/clue-editor-test.js (uses existing jsdom dependency).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');
const source = fs.readFileSync(__dirname + '/../puzzlepath-booking.php', 'utf8');
const functions = ['showEditClueForm', 'editRequiresAnswer', 'updateRequiredAnswerWarning',
    'toggleEditInputOptions', 'saveClueChanges', 'editClue'];
function extract(name) {
    const marker = '    function ' + name + '(';
    assert.equal(source.split(marker).length - 1, 1, name + ' must have one implementation');
    const start = source.indexOf(marker);
    const end = source.indexOf('\n    function ', start + marker.length);
    return source.slice(start, end).replace(/<\?php[\s\S]*?\?>/g, 'fixture');
}
const dom = new JSDOM('<div id="edit-clue-modal"><div id="edit-clue-content"></div></div>', {runScripts: 'outside-only'});
const w = dom.window;
let posts = [], alerts = [];
w.alert = text => alerts.push(text);
w.setTimeout = fn => fn();
w.jQuery = {post: (url, data, callback) => {posts.push({data, callback}); return {fail() {}};}};
functions.forEach(name => w.eval(extract(name)));
const field = id => w.document.getElementById(id);
function fixture(overrides = {}) {
    return {id: 501, hunt_id: 501, clue_order: 1, title: 'Fixture', clue_text: 'Fixture question',
        answer: 'Reference "quoted" <value>', required_answer: null, input_type: 'text',
        validation_type: 'exact', is_active: true, ...overrides};
}
for (const missing of [null, '', undefined, '   ']) {
    w.showEditClueForm(fixture({required_answer: missing}));
    assert.equal(field('edit-required-answer').value, missing ?? '');
    assert.equal(field('edit-required-answer-warning').hidden, false);
    assert.equal(posts.length, 0, 'Opening must not save');
    w.saveClueChanges();
    assert.equal(posts.length, 0, 'Missing validation answer must not be submitted');
}
w.showEditClueForm(fixture());
field('edit-answer').value = 'Explicit "copy" <safe> & value';
field('edit-answer').dispatchEvent(new w.Event('input'));
assert.equal(field('edit-required-answer').value, '', 'Editing reference must not auto-copy');
field('copy-reference-answer').click();
assert.equal(field('edit-required-answer').value, field('edit-answer').value);
assert.equal(field('edit-required-answer-warning').hidden, true);
assert.equal(posts.length, 0, 'Copy must not save');
w.saveClueChanges();
assert.equal(posts.length, 1);
assert.equal(posts[0].data.required_answer, 'Explicit "copy" <safe> & value');
assert.equal(posts[0].data.clue_id, '501');
assert.equal(posts[0].data.action, 'save_clue');
posts = [];
w.showEditClueForm(fixture({required_answer: 'Stored "answer" <safe>'}));
assert.equal(field('edit-required-answer').value, 'Stored "answer" <safe>');
assert.equal(field('edit-required-answer-warning').hidden, true);
w.showEditClueForm(fixture({required_answer: '0'}));
assert.equal(field('edit-required-answer').value, '0');
assert.equal(field('edit-required-answer-warning').hidden, true);
for (const config of [{validation_type:'any'}, {input_type:'none'}, {input_type:'photo'},
    {input_type:'number',validation_type:'numeric_range'}]) {
    w.showEditClueForm(fixture(config));
    assert.equal(field('edit-required-answer-warning').hidden, true);
    assert.equal(field('edit-required-answer').required, false);
}
w.showEditClueForm(fixture({input_type:'photo'}));
field('edit-input-type').value = 'text';
w.toggleEditInputOptions();
assert.equal(field('edit-required-answer-warning').hidden, false);
w.editClue(501);
assert.equal(posts.at(-1).data.action, 'get_clue');
posts.at(-1).callback({success:true, data:fixture()});
assert.equal(field('edit-required-answer').value, '');
const ajax = source.slice(source.indexOf('function puzzlepath_get_quest_clues_ajax()'), source.indexOf("add_action('wp_ajax_get_quest_clues'"));
assert(!ajax.includes('<script>'), 'AJAX markup must not ship a competing editor');
for (const name of ['initializeSortableClues','saveClueOrder','toggleClueStatus','deleteClue','refreshCluesList']) {
    assert.equal(source.split('    function ' + name + '(').length - 1, 1, name + ' preserved once');
}
assert(source.includes('ensureClueSorting();'), 'Sorting must initialize after AJAX markup insertion');
dom.window.close();
console.log('PASS: blank display, warnings, explicit copy, safe answer rendering, save payload, type changes and one editor. No network/database calls.');
