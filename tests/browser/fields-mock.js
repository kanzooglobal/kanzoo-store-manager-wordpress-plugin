// Custom fields a suite installs for itself, for the mock REST server.
//
// The shared fixture in products-mock.js gives every product the same six
// fields. A suite that needs other kinds — fields on variations, and the
// awkward cases real stores have — installs its own set with
// POST __fixture/custom-fields, and it stays in place until the harness is
// reset. Nothing changes for a suite that never installs one.
//
// What a save does here mirrors FieldValues and FieldSanitizer: only fields
// on the list, and only ones that may be edited, are written, and every
// problem comes back at once, keyed by field.

let fixture = null;

function reset() {
  fixture = null;
}

/**
 * Install a set of fields.
 *
 * `fields` are definitions in the shape the API sends, with `scope` saying
 * whether each is on products or on variations; `values` holds what each
 * product or variation has stored, keyed by its id.
 */
function install(body) {
  fixture = {
    fields: Array.isArray(body.fields) ? body.fields : [],
    sections: Array.isArray(body.sections) && body.sections.length
      ? body.sections
      : [{ id: 'fixture', label: 'More about it', order: 100 }],
    values: body.values || {},
  };

  return { status: 200, payload: { data: { installed: fixture.fields.length } } };
}

function active() {
  return fixture !== null;
}

function definitions(scope) {
  return fixture.fields
    .filter((field) => (field.scope || 'product') === scope)
    .map((field) => ({
      section: 'fixture', description: '', placeholder: '', required: false, readonly: false,
      order: 50, options: [], validation: {}, conditional: [], editable: true, ...field, scope,
    }));
}

const LISTS = ['multiselect', 'checkbox_group', 'gallery'];

function blank(definition) {
  if (LISTS.includes(definition.type)) return [];
  if (definition.type === 'toggle' || definition.type === 'checkbox') return false;
  return '';
}

function storedValues(id, scope) {
  const held = fixture.values[id] || {};
  const values = {};

  definitions(scope).forEach((definition) => {
    values[definition.key] = definition.key in held ? held[definition.key] : blank(definition);
  });

  return values;
}

/** What a product or variation record carries for its custom fields. */
function recordFields(id, scope) {
  const defs = definitions(scope);

  return {
    customFields: defs,
    customFieldSections: fixture.sections.filter((section) => defs.some((definition) => definition.section === section.id)),
    customFieldValues: storedValues(id, scope),
    customFieldMedia: {},
  };
}

function isEmpty(definition, value) {
  if (Array.isArray(value)) return value.length === 0;
  if (value === null || value === undefined) return true;
  if (typeof value === 'boolean') return false;
  return String(value).trim() === '';
}

// Mirrors FieldSanitizer::validate for the kinds the suites use.
function problem(definition, value) {
  if (definition.required && isEmpty(definition, value)) return 'Please fill this in.';
  if (isEmpty(definition, value)) return '';

  const rules = definition.validation || {};

  switch (definition.type) {
    case 'number':
      if (Number.isNaN(Number(value))) return 'Please enter a number.';
      if (rules.min !== undefined && Number(value) < rules.min) return `Please enter ${rules.min} or more.`;
      break;
    case 'select':
    case 'radio':
      if (!(definition.options || []).some((option) => String(option.value) === String(value))) return 'Please choose one of the listed options.';
      break;
    case 'multiselect':
    case 'checkbox_group':
      if (!Array.isArray(value) || value.some((entry) => !(definition.options || []).some((option) => String(option.value) === String(entry)))) {
        return 'Please choose from the listed options.';
      }
      break;
    default:
      break;
  }

  return '';
}

/**
 * Save submitted custom fields for a product or a variation.
 *
 * @return {Object} `{ errors }` when anything is wrong, and nothing written.
 */
function save(id, scope, submitted) {
  const errors = {};
  const writes = {};

  definitions(scope).forEach((definition) => {
    if (!(definition.key in (submitted || {}))) return;
    // A read-only field is never written, whatever the browser sent.
    if (definition.editable === false) return;

    const value = submitted[definition.key];
    const message = problem(definition, value);

    if (message) {
      errors[definition.key] = message;
    } else {
      writes[definition.key] = value;
    }
  });

  if (Object.keys(errors).length) return { errors };

  fixture.values[id] = { ...(fixture.values[id] || {}), ...writes };

  return { errors: {} };
}

function handle(method, path, query, body) {
  if (path === '__fixture/custom-fields' && method === 'POST') return install(body);

  return null;
}

module.exports = { handle, reset, active, recordFields, save };
