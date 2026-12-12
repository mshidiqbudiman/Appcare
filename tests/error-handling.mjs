import assert from 'node:assert/strict';
import { errorMessage, loginErrorMessage } from '../resources/js/state.js';
import { useFormValidation } from '../resources/js/validation.js';

assert.equal(errorMessage({response:{status:500,data:{message:'internal detail',errors:{email:['private detail']}}}}),'Something went wrong. Please try again later.');
assert.equal(errorMessage({response:{status:422,data:{errors:{email:['Email is required.']}}}}),'Email is required.');
assert.equal(errorMessage({response:{status:401}}),'Please sign in to continue.');
assert.equal(loginErrorMessage({response:{status:401,data:{message:'Invalid credentials.'}}}),'Incorrect email or password.');
assert.equal(loginErrorMessage({response:{status:422,data:{errors:{email:['Email is required.']}}}}),'Email is required.');
assert.equal(errorMessage({response:{status:403}}),'You do not have permission to do that.');
assert.equal(errorMessage({response:{status:404}}),'The requested resource was not found.');
assert.equal(errorMessage({response:{status:429}}),'Too many requests. Please try again later.');
const validation=useFormValidation();
validation.server({response:{status:500,data:{errors:{email:['private detail']}}}});
assert.deepEqual(Object.keys(validation.errors),[]);
