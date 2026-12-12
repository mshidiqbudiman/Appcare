import { reactive } from 'vue';

// Works with the existing HTML constraints, while keeping errors beside fields.
export function useFormValidation() {
  const errors = reactive({});
  const touched = reactive({});
  let submitted = false;

  function validateField(element) {
    if (!element?.name) return true;
    const valid = element.checkValidity();
    errors[element.name] = valid ? '' : element.validationMessage;
    return valid;
  }
  function interact(event) {
    const element = event.target;
    if (!element?.name) return;
    touched[element.name] = true;
    validateField(element);
  }
  function validate(form) {
    submitted = true;
    let valid = true;
    for (const element of form.elements) if (element.name && !validateField(element)) valid = false;
    return valid;
  }
  function server(error) {
    if (error.response?.status !== 422) return;
    for (const [name, messages] of Object.entries(error.response?.data?.errors || {})) {
      touched[name] = true;
      errors[name] = Array.isArray(messages) ? messages[0] : String(messages);
    }
  }
  function reset() {
    submitted = false;
    for (const key of Object.keys(errors)) delete errors[key];
    for (const key of Object.keys(touched)) delete touched[key];
  }
  return { errors, touched, interact, validate, server, reset, get submitted() { return submitted; } };
}
