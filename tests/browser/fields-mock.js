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

// Documents in the library, for file fields. Mirrors MediaPresenter::file.
let files = [];
let nextFileId = 1500;

function fileRecord(id, filename, size) {
  const extension = filename.includes('.') ? filename.split('.').pop().toUpperCase() : '';
  return {
    id, title: filename.replace(/\.[^.]+$/, ''), filename, mime: extension === 'PDF' ? 'application/pdf' : 'application/octet-stream',
    typeLabel: extension ? `${extension} file` : 'File',
    size, sizeLabel: size >= 1024 ? `${Math.round(size / 1024)} KB` : `${size} B`,
    url: `http://localhost:${process.env.KZSM_PORT || 8765}/wp-content/uploads/${filename}`,
    icon: 'data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2032%22%3E%3Crect%20width%3D%2224%22%20height%3D%2232%22%20fill%3D%22%23ccc%22%2F%3E%3C%2Fsvg%3E',
    isImage: false,
  };
}

function buildFiles() {
  return [fileRecord(1401, 'care-guide.pdf', 120000), fileRecord(1402, 'warranty.docx', 64000)];
}

// What each upload asked for, so a suite can see what the browser sent:
// Playwright does not show a multipart body that carries a file.
let uploads = [];

function reset() {
  fixture = null;
  files = buildFiles();
  nextFileId = 1500;
  uploads = [];
}

reset();

// Mirrors MediaLibrary: what could run from the shop's address is never taken.
const BLOCKED = /\.(php\d?|phtml|phar|html?|xhtml|svgz?|xml|js|mjs|exe|sh|bat|cmd|jar|swf|hta)$/i;
const MAX_UPLOAD = 8 * 1024 * 1024;

/** The fields of a multipart upload, and its file's name and size. */
function multipart(raw) {
  const parts = {};
  String(raw || '').split(/-{2,}[^\r\n]*\r?\n/).forEach((part) => {
    const name = /name="([^"]+)"/.exec(part);
    if (!name) return;
    const content = part.split(/\r?\n\r?\n/).slice(1).join('\n\n').replace(/\r?\n$/, '');
    const filename = /filename="([^"]*)"/.exec(part);
    parts[name[1]] = filename ? { filename: filename[1], size: Buffer.byteLength(content) } : content;
  });
  return parts;
}

function uploadFile(body) {
  const parts = multipart(body.__raw);
  const upload = parts.file;
  uploads.push({ kind: parts.kind, types: parts.types || '', maxSize: parts.maxSize || '', filename: upload ? upload.filename : '' });
  const only = String(parts.types || '').split(/[\s,]+/).filter(Boolean).map((type) => type.replace(/^\./, '').toLowerCase());
  const maxSize = Number(parts.maxSize || 0);
  const refuse = (message) => ({ status: 400, payload: { code: 'kzsm_upload_failed', message, data: { status: 400 } } });

  if (!upload || !upload.filename) return refuse('No file was received. Please choose a file and try again.');

  const extension = upload.filename.split('.').pop().toLowerCase();
  if (BLOCKED.test(upload.filename) || (only.length && !only.includes(extension))) {
    return refuse(only.length ? `That kind of file cannot be added here. It takes ${only.map((type) => type.toUpperCase()).join(', ')}.` : 'That kind of file cannot be added here.');
  }
  const limit = maxSize > 0 ? Math.min(maxSize, MAX_UPLOAD) : MAX_UPLOAD;
  if (upload.size > limit) {
    return refuse(`That file is too large. The most that can be added here is ${Math.round(limit / 1048576)} MB.`);
  }

  const created = fileRecord(nextFileId++, upload.filename, upload.size);
  files.unshift(created);
  return { status: 201, payload: { data: created } };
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
  const values = storedValues(id, scope);
  const media = { ...(fixture.media[id] || {}) };

  // Mirrors FieldValues::media_for for files: the record, or one saying it has gone.
  defs.filter((definition) => definition.type === 'file').forEach((definition) => {
    const held = Number(values[definition.key] || 0);
    media[definition.key] = held > 0 ? (files.find((file) => file.id === held) || { id: held, missing: true }) : null;
  });

  return {
    customFields: defs,
    customFieldSections: fixture.sections.filter((section) => defs.some((definition) => definition.section === section.id)),
    customFieldValues: values,
    customFieldMedia: media,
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
    // Mirrors MediaLibrary::validate_file_ids.
    case 'file': {
      const held = files.find((file) => file.id === Number(value));
      if (!held) return 'That file is no longer in your library. Please choose again.';
      const types = rules.mimeTypes || [];
      if (types.length && !types.includes(held.filename.split('.').pop().toLowerCase())) {
        return `That kind of file cannot be added here. It takes ${types.map((type) => type.toUpperCase()).join(', ')}.`;
      }
      break;
    }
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
  if (path === '__fixture/uploads' && method === 'GET') return { status: 200, payload: { data: uploads } };

  // Files for file fields; photos stay with products-mock.js.
  if (path === 'media' && method === 'GET' && query.get('kind') === 'file') {
    const search = String(query.get('search') || '').toLowerCase();
    const only = String(query.get('types') || '').split(/[\s,]+/).filter(Boolean);
    const matching = files.filter((file) => (!search || file.filename.includes(search))
      && (!only.length || only.includes(file.filename.split('.').pop().toLowerCase())));
    return { status: 200, payload: { data: matching, meta: { pagination: { page: 1, perPage: 24, total: matching.length } } } };
  }

  if (path === 'media' && method === 'POST' && body && body.__raw && multipart(body.__raw).kind === 'file') {
    return uploadFile(body);
  }

  return null;
}

module.exports = { handle, reset, active, recordFields, check, save, useLibrary };
