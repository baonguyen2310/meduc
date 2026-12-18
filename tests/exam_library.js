/* Run the classroom exam library against school-specific and shared sets. */
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');

class Node {
  constructor() {
    this.hidden = false;
    this.value = '';
    this.children = [];
    this.events = {};
    this.dataset = {};
    this.attributes = new Set();
  }
  append(child) { this.children.push(child); }
  replaceChildren() { this.children = []; }
  setAttribute() {}
  toggleAttribute(name, enabled) {
    if (enabled) this.attributes.add(name);
    else this.attributes.delete(name);
  }
  addEventListener(name, fn) { this.events[name] = fn; }
  scrollIntoView() {}
  focus() {}
  querySelector(selector) { return selector.includes('first-child') ? this.children[0] : this.children.at(-1); }
}

const source = fs.readFileSync(path.join(__dirname, '../templates/app01/assets/meduc-v2/classroom.js'), 'utf8');
const block = source.slice(source.indexOf('  // Exam library:'), source.indexOf('  // The old FAQ'));

function fixture(type, labels) {
  const filter = new Node();
  const legacySchool = type ? null : new Node();
  const picker = type ? null : new Node();
  const count = new Node();
  const schoolTitle = new Node();
  const empty = new Node();
  const pagination = new Node();
  const cards = labels.map(label => {
    const card = new Node();
    card.dataset = {quizSchool: label, quizSchoolCode: label};
    card.number = new Node();
    card.querySelector = () => card.number;
    return card;
  });
  const holder = {
    dataset: {mcrQuiz: '1', mcrExamType: type},
    querySelectorAll: () => cards,
    querySelector: selector => selector.includes('no-school') ? empty : pagination
  };
  filter.closest = () => holder;
  const filterChildren = {
    '[data-mcr-quiz-filter-count]': count,
    '[data-mcr-quiz-school]': legacySchool,
    '[data-mcr-school-picker]': picker,
    '[data-mcr-exam-school]': schoolTitle
  };
  filter.querySelector = selector => filterChildren[selector];
  const quizLists = new Map();
  vm.runInNewContext(block, {
    $$: () => [filter], document: {createElement: () => new Node()}, reducedMotion: true,
    quizLists, schoolName: code => code
  });
  return {
    visible: () => cards.flatMap((card, index) => card.hidden ? [] : [index + 1]),
    cards, choose: quizLists.get(1), count, empty, schoolTitle, pagination, legacySchool
  };
}

const labels = Array.from({length: 90}, (_, index) => `Trường ${Math.floor(index / 5) + 1}`);
const final = fixture('final', labels);
assert.deepEqual(final.visible(), [], 'Final exams require a school first');
final.choose('Trường 2');
assert.deepEqual(final.visible(), [6, 7, 8, 9, 10]);
assert.equal(final.count.textContent, '5 đề');
assert.equal(final.schoolTitle.textContent, 'Trường 2');
assert.equal(final.pagination.hidden, true);
assert.equal(final.empty.hidden, true);
assert.equal(final.cards[5].number.textContent, ' 1/5');
assert.equal(final.cards[10].attributes.has('data-quiz-excluded'), true);
final.choose('Trường 18');
assert.deepEqual(final.visible(), [86, 87, 88, 89, 90]);
final.choose('Trường chưa có đề');
assert.deepEqual(final.visible(), []);
assert.equal(final.empty.hidden, false);

for (const type of ['midterm', 'practical', 'final']) {
  const shared = fixture(type, ['', '', '']);
  shared.choose('Trường 18');
  assert.deepEqual(shared.visible(), [1, 2, 3], `Shared ${type} exams should remain available`);
}

const legacy = fixture('', labels);
assert.equal(legacy.legacySchool.children.length, 18);
assert.deepEqual(legacy.visible(), [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
for (let i = 0; i < 8; i++) legacy.pagination.children.at(-1).events.click();
assert.deepEqual(legacy.visible(), [81, 82, 83, 84, 85, 86, 87, 88, 89, 90]);
legacy.legacySchool.value = 'Trường 2';
legacy.legacySchool.events.change();
assert.deepEqual(legacy.visible(), [6, 7, 8, 9, 10]);
console.log('Mock exam school scope, numbering, shared sets, empty states and legacy pagination passed.');
