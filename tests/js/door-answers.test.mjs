import test from 'node:test';
import assert from 'node:assert/strict';
import { lengthFields, payload } from '../../resources/js/door/answers.js';

const form = (pairs) => { const f = new FormData(); pairs.forEach(([k, v]) => f.append(k, v)); return f; };
const read = (f) => Object.fromEntries([...f.entries()]);

test('a length in months is sent without dates', () => {
    const f = payload(form([['institution_name', 'UBa'], ['length', '3'], ['start_date', '2027-01-04'], ['end_date', ''], ['academic_level', 'hnd'], ['student_id', '']]), 'details', 'academic');
    assert.deepEqual(read(f), { institution_name: 'UBa', academic_level: 'hnd', student_id: '', duration_type: 'predefined', predefined_duration_months: '3' });
});

test('exact dates are sent as they are, and school questions are left out for a company', () => {
    const f = payload(form([['length', 'custom'], ['start_date', '2027-01-04'], ['end_date', '2027-03-04'], ['academic_level', 'hnd'], ['student_id', 'x']]), 'details', 'corporate');
    assert.deepEqual(read(f), { start_date: '2027-01-04', end_date: '2027-03-04', duration_type: 'custom' });
});

test('no length chosen still asks the server, which answers under the length question', () => {
    assert.equal(payload(form([]), 'details', 'independent').get('duration_type'), 'predefined');
    assert.equal(lengthFields('duration_type'), 'predefined_duration_months');
    assert.equal(lengthFields('goals.0'), 'goals');
});

test('an empty file box is not sent, a real letter is', () => {
    const empty = form([['length', '1']]); empty.append('internship_letter', new File([], ''));
    assert.equal(payload(empty, 'details', 'academic').has('internship_letter'), false);
    const real = form([['length', '1']]); real.append('internship_letter', new File(['x'], 'letter.pdf'));
    assert.equal(payload(real, 'details', 'academic').get('internship_letter').name, 'letter.pdf');
});

test('one goal is the main goal, and exploring sets its own time', () => {
    assert.equal(payload(form([['goals[]', 'first_job']]), 'goals', '').get('primary_goal'), 'first_job');
    assert.equal(payload(form([['exploring', '1']]), 'goals', '').get('goal_timeline'), 'exploring');
});
