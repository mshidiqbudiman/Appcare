import assert from 'node:assert/strict';
import { useFormValidation } from '../resources/js/validation.js';

const validation = useFormValidation();
const title = { name: 'title', valid: false, validationMessage: 'Title is required.', checkValidity() { return this.valid; } };
const description = { name: 'description', valid: false, validationMessage: 'Description is required.', checkValidity() { return this.valid; } };
const form = { elements: [title, description] };

assert.deepEqual(Object.keys(validation.errors), []);
validation.interact({ target: title });
assert.equal(validation.errors.title, 'Title is required.');
assert.equal(validation.errors.description, undefined);
title.valid = true;
validation.interact({ target: title });
assert.equal(validation.errors.title, '');
assert.equal(validation.validate(form), false);
assert.equal(validation.errors.description, 'Description is required.');
description.valid = true;
validation.interact({ target: description });
assert.equal(validation.validate(form), true);
validation.server({ response: { status: 422, data: { errors: { title: ['Already exists.'] } } } });
assert.equal(validation.errors.title, 'Already exists.');
validation.interact({ target: title });
assert.equal(validation.errors.title, '');
validation.reset();
assert.deepEqual(Object.keys(validation.errors), []);
