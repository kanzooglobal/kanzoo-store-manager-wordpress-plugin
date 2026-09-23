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

// The photo library products-mock.js keeps, so ids can be checked against it.
let library = () => [];

function useLibrary(photos) {
  library = photos;
}

const inLibrary = (id) => library().some((photo) => photo.id === Number(id));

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
    media: body.media || {},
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
    customFieldMedia: fixture.media[id] || {},
  };
}

function isEmpty(definition, value) {
  if (Array.isArray(value)) return value.length === 0;
  if (value === null || value === undefined) return true;
  if (typeof value === 'boolean') return false;
  // Mirrors FieldSanitizer::is_no_file: no id, or 0, is an empty photo or file.
  if (['image', 'file'].includes(definition.type) && /^\s*-?\d+\s*$/.test(String(value)) && Number(value) <= 0) return true;
  return String(value).trim() === '';
}

// Mirrors FieldSanitizer::validate for the kinds the suites use.
function problem(definition, value) {
  const rules = definition.validation || {};

  if (definition.type === 'gallery' && rules.minItems && Array.isArray(value) && value.length < rules.minItems) {
    return `Please choose at least ${rules.minItems} photos.`;
  }
  if (definition.required && isEmpty(definition, value)) return 'Please fill this in.';
  if (isEmpty(definition, value)) return '';

  switch (definition.type) {
    case 'number':
      if (Number.isNaN(Number(value))) return 'Please enter a number.';
      if (rules.min !== undefined && Number(value) < rules.min) return `Please enter ${rules.min} or more.`;
      break;
    case 'select':
    case 'radio':
      if (!(definition.options || []).some((option) => String(option.value) === String(value))) return 'Please choose one of the listed options.';
      break;
    // Mirrors MediaLibrary::validate_ids and the gallery limits.
    case 'image':
      if (!inLibrary(value)) return 'One of those images is no longer in your library. Please choose again.';
      break;
    case 'gallery':
      if (!Array.isArray(value)) return 'Please choose photos from your library.';
      if (rules.maxItems && value.length > rules.maxItems) return `This field holds at most ${rules.maxItems} photos.`;
      if (value.some((id) => !inLibrary(id))) return 'One of those images is no longer in your library. Please choose again.';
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

  if (rules.pattern && !new RegExp(rules.pattern).test(String(value))) {
    return rules.message || 'That is not in the format this field expects.';
  }

  return '';
}

// Mirrors FieldConditions::matches, which reads each operator as ACF does.
function ruleHolds(rule, raw) {
  const value = typeof raw === 'boolean' || Array.isArray(raw) ? raw : String(raw ?? '');
  const list = Array.isArray(value) ? value.map(String) : null;
  const text = typeof value === 'boolean' ? (value ? '1' : '0') : (list ? list.join(',') : value);
  const expected = String(rule.value ?? '');
  const blank = typeof value === 'boolean' ? !value : (list ? !list.length : value === '');
  const numeric = !list && typeof value !== 'boolean' && value.trim() !== '' && !Number.isNaN(Number(value));

  switch (rule.operator) {
    case '==': return list ? list.includes(expected) : text === expected;
    case '!=': return list ? !list.includes(expected) : text !== expected;
    case '==empty': return blank;
    case '!=empty': return !blank;
    case '==contains': return list ? list.includes(expected) : text.includes(expected);
    case '!=contains': return list ? !list.includes(expected) : !text.includes(expected);
    case '==pattern': return new RegExp(expected, 'i').test(text);
    case '<': return list ? list.length < Number(expected) : numeric && Number(value) < Number(expected);
    case '>': return list ? list.length > Number(expected) : numeric && Number(value) > Number(expected);
    default: return false;
  }
}

function shows(definition, valueOf) {
  const conditional = definition.conditional || [];
  return !conditional.length || conditional.some((group) => group.every((rule) => ruleHolds(rule, valueOf(rule.field))));
}

/**
 * Check submitted custom fields, writing nothing.
 *
 * For a new product every required field that is showing must have been
 * sent, as FieldValues::validate asks.
 *
 * @return {Object} `{ errors, writes }`.
 */
function check(id, scope, submitted, isNew = false) {
  const errors = {};
  const writes = {};
  const defs = definitions(scope);
  const stored = storedValues(id, scope);

  // Mirrors FieldValues::hidden: worked out from what the save would leave.
  const leaves = { ...stored };
  defs.forEach((definition) => {
    if (definition.key in (submitted || {}) && definition.editable !== false) leaves[definition.key] = submitted[definition.key];
  });
  const hidden = new Set(defs.filter((definition) => !shows(definition, (key) => leaves[key])).map((definition) => definition.key));

  defs.forEach((definition) => {
    if (!(definition.key in (submitted || {}))) return;
    // A read-only field is never written, whatever the browser sent.
    if (definition.editable === false) return;
    // Nor is a hidden one: it is not required, and what it holds is kept.
    if (hidden.has(definition.key)) return;

    const value = submitted[definition.key];
    const message = problem(definition, value);

    if (message) {
      errors[definition.key] = message;
    } else {
      writes[definition.key] = value;
    }
  });

  if (isNew) {
    defs.forEach((definition) => {
      if (definition.required && definition.editable !== false && !hidden.has(definition.key) && !(definition.key in (submitted || {}))) {
        errors[definition.key] = 'Please fill this in.';
      }
    });
  }

  return { errors, writes };
}

/**
 * Save submitted custom fields for a product or a variation.
 *
 * @return {Object} `{ errors }`; when there are any, nothing was written.
 */
function save(id, scope, submitted, isNew = false) {
  const { errors, writes } = check(id, scope, submitted, isNew);

  if (Object.keys(errors).length) return { errors };

  fixture.values[id] = { ...(fixture.values[id] || {}), ...writes };

  return { errors: {} };
}

function handle(method, path, query, body) {
  if (path === '__fixture/custom-fields' && method === 'POST') return install(body);

  return null;
}

module.exports = { handle, reset, active, recordFields, check, save, useLibrary };
