/* global wp */
(() => {
  'use strict';
  const { createElement: h, createRoot, useState, useEffect, useRef } = wp.element;
  const t = (text) => wp.i18n.__(text, 'sme-core');
  const root = document.getElementById('sme-settings');
  const config = JSON.parse(root.dataset.config);
  const weekdays = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
  const labels = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'].map(t);
  const regions = new Intl.DisplayNames([document.documentElement.lang || 'en'], { type: 'region' });
  const countries = config.countries
    .map((code) => [code, regions.of(code)])
    .sort((a, b) => a[1].localeCompare(b[1]));
  const categories = new Map();
  for (const [code, entry] of Object.entries(config.types)) {
    if (!categories.has(entry.category)) categories.set(entry.category, []);
    categories.get(entry.category).push([code, entry.label]);
  }
  const groups = [...categories].sort(([a], [b]) =>
    a === 'General' ? -1 : b === 'General' ? 1 : a.localeCompare(b),
  );
  function definition(code) {
    const entry = config.types[code];
    return entry
      ? h(
          'a',
          { href: entry.url, target: '_blank', rel: 'noopener noreferrer', className: 'bd-definition' },
          t('Schema.org definition') + ' - ' + entry.label,
          icon('external'),
        )
      : h(
          'span',
          { className: 'bd-muted' },
          t('Previous type retained. Choose a replacement to update your public markup.'),
        );
  }
  const tabs = [
    'Profile',
    'Locations',
    'Opening hours',
    'Links',
    'Legal',
    ...(config.forms ? ['Enquiries'] : []),
  ];
  const panels = [
    [
      'name',
      'local_type',
      'additional_types',
      'specialism',
      'summary',
      'phone',
      'email',
      'contact_page', 'actions', 'travel', 'disclaimer', 'accessibility_page',
      'areas',
    ],
    ['address', 'address2', 'town', 'region', 'postcode', 'country', 'coordinates', 'directions', 'branches'],
    ['hours'],
    ['profile', 'instagram', 'facebook', 'linkedin'],
    [
      'legal_name',
      'company_no',
      'vat',
      'jurisdiction',
      'registered',
      'registered_town',
      'registered_region',
      'registered_postcode',
      'registered_country',
      'disclosure',
    ],
    ['form'],
  ];
  const help = {
    local_type:
      'Choose the closest description of your public premises for search engines. Choose online business if customers cannot visit.',
    coordinates:
      'Optional decimal degrees. Latitude runs from -90 to 90 and longitude from -180 to 180. Enter both or neither.',
    phone: 'Include your country code, for example +44. Use 5 to 15 digits.',
    email: 'Visible to visitors. Set private enquiry recipients in Contact Forms.',
    areas: 'Press Enter after each area. These areas apply to all services.',
    profile: 'Paste your public Google Maps or Google Business Profile link.',
    registered: 'The legal address displayed in the footer. This can differ from the visiting address.',
    jurisdiction: 'Where the business was legally registered, for example England and Wales.',
    company_no: 'Use your official registration identifier. Keep any leading zeros.',
    vat: 'Use your tax registration number including any country prefix.',
    contact_page: 'The published page linked from contact buttons.',
    directions: 'Paste an HTTPS link to a map or directions for visitors.',
    disclosure: 'Public regulatory details required for your business.',
    country: 'Choose the country of this visiting address. Its two-letter code is saved automatically.',
  };
  const button = (text, onClick, className = 'button', props = {}) =>
    h('button', { type: 'button', className, onClick, ...props }, text);
  const icon = (name) => h('span', { className: 'dashicons dashicons-' + name, 'aria-hidden': true });
  const grid = (...children) => h('div', { className: 'bd-grid' }, ...children);
  const card = (title, symbol, ...children) =>
    h('section', { className: 'sme-card bd-card' }, h('h2', {}, icon(symbol), t(title)), ...children);
  const option = ([value, label]) => h('option', { key: value, value }, label);
  const radio = (name, values, selected, set) =>
    h(
      'div',
      { className: 'bd-radios', role: 'group', 'aria-label': t('Hours options') },
      ...values.map(([value, label]) =>
        h(
          'label',
          { key: value },
          h('input', { type: 'radio', name, value, checked: selected === value, onChange: () => set(value) }),
          t(label),
        ),
      ),
    );
  function Hint({ text, id }) {
    const [visible, show] = useState(false);
    const ref = useRef(null);
    const [offset, move] = useState(0);
    useEffect(() => {
      if (visible) {
        const box = ref.current.getBoundingClientRect();
        move(Math.min(0, window.innerWidth - 16 - box.right + offset) + Math.max(0, 12 - box.left + offset));
      }
    }, [visible]);
    return h(
      'span',
      {
        className: 'bd-hint',
        onMouseEnter: () => show(true),
        onMouseLeave: () => show(false),
        onBlur: () => show(false),
        onKeyDown: (e) => {
          if (e.key === 'Escape') show(false);
        },
      },
      button('?', () => show(true), 'bd-info', {
        'aria-label': t('Help'),
        'aria-expanded': visible,
        'aria-describedby': id,
        onFocus: () => show(true),
      }),
      h(
        'span',
        { role: 'tooltip', ref, id, hidden: !visible, style: { transform: 'translateX(' + offset + 'px)' } },
        t(text),
      ),
    );
  }
  // Keep DOM focus on the labelled field. Only an explicit choice changes the stored code.
  function Choices({ input, items, empty, categorized = false }) {
    const [query, search] = useState(null);
    const [active, highlight] = useState(-1);
    const [above, flip] = useState(false);
    const field = useRef(null);
    const list = useRef(null);
    const open = query !== null;
    const listId = input.id + '-options';
    const entries = categorized ? items : [['', items]];
    const options = [
      ['', t(empty)],
      ...entries.flatMap(([group, rows]) => rows.map(([value, label]) => [value, label, group])),
    ];
    const label = options.find(([value]) => value === input.value)?.[1] ?? input.value;
    const term = query?.trim().toLowerCase();
    const matches = term
      ? options.filter(
          ([value, text]) =>
            text.toLowerCase().includes(term) ||
            value.toLowerCase().includes(term) ||
            (categorized &&
              config.types[value]?.synonyms.some((alias) => alias.toLowerCase().includes(term))),
        )
      : options;
    const optionId = (index) => listId + '-' + index;

    function show(text = '') {
      if (!open) {
        const rect = field.current.getBoundingClientRect();
        flip(innerHeight - rect.bottom < 285 && rect.top > innerHeight - rect.bottom);
        field.current.focus({ preventScroll: true });
      }
      search(text);
      highlight(text ? 0 : options.findIndex(([value]) => value === input.value));
    }
    function close() {
      search(null);
      highlight(-1);
    }
    function choose(index) {
      if (!matches[index]) return;
      const value = matches[index][0];
      if (value !== input.value) input.onChange({ target: { value } });
      close();
    }
    function navigate(event) {
      if (event.nativeEvent.isComposing || event.ctrlKey || event.metaKey) return;
      const { key } = event;
      if (key === 'ArrowDown' || key === 'ArrowUp') {
        event.preventDefault();
        if (!open) show();
        else highlight(Math.max(0, Math.min(matches.length - 1, active + (key === 'ArrowDown' ? 1 : -1))));
      } else if (key === 'Enter') {
        event.preventDefault();
        if (open) choose(active);
        else show();
      } else if (open && key === 'Escape') {
        event.preventDefault();
        close();
      } else if (!open && key.length === 1 && !event.altKey) {
        event.preventDefault();
        show(key === ' ' ? '' : key);
      }
    }
    wp.element.useLayoutEffect(() => {
      if (!open) return;
      const box = list.current;
      const row = document.getElementById(optionId(active));
      if (!row || active === 0) box.scrollTop = 0;
      else if (row.offsetTop < box.scrollTop) box.scrollTop = row.offsetTop;
      else if (row.offsetTop + row.offsetHeight > box.scrollTop + box.clientHeight)
        box.scrollTop = row.offsetTop + row.offsetHeight - box.clientHeight;
    }, [active, query]);

    return h(
      'div',
      { className: 'bd-picker' },
      h('input', {
        ...input,
        ref: field,
        type: 'text',
        role: 'combobox',
        autoComplete: 'off',
        spellCheck: false,
        value: open ? query : label,
        placeholder: open ? t('Search options') : '',
        'aria-expanded': open,
        'aria-autocomplete': 'list',
        'aria-controls': open ? listId : undefined,
        'aria-activedescendant': open && matches[active] ? optionId(active) : undefined,
        onClick: (event) => {
          if (!open) show();
          else if (event.clientX > field.current.getBoundingClientRect().right - 36) close();
        },
        onChange: (event) => show(event.target.value),
        onKeyDown: navigate,
        onBlur: close,
      }),
      open &&
        h(
          'div',
          {
            className: 'bd-popup' + (above ? ' bd-above' : ''),
            onMouseDown: (event) => event.preventDefault(),
          },
          h(
            'div',
            { id: listId, ref: list, role: 'listbox', 'aria-labelledby': input.id + '-label' },
            ...matches.map(([code, text, group], index) =>
              h(
                wp.element.Fragment,
                { key: code },
                group &&
                  matches[index - 1]?.[2] !== group &&
                  h('div', { className: 'bd-group', 'aria-hidden': true }, t(group)),
                h(
                  'div',
                  {
                    role: 'option',
                    id: optionId(index),
                    'aria-selected': code === input.value,
                    className: active === index ? 'bd-active' : '',
                    onClick: () => choose(index),
                  },
                  text,
                ),
              ),
            ),
          ),
          !matches.length && h('div', { className: 'bd-empty' }, t('No matching options')),
          h(
            'span',
            { 'aria-live': 'polite', 'aria-atomic': true, className: 'screen-reader-text' },
            matches.length ? matches.length + ' ' + t('options available') : t('No matching options'),
          ),
        ),
    );
  }
  function Areas({ input }) {
    const [draft, set] = useState('');
    const list = input.value.split(/\r?\n/).filter(Boolean);
    const update = (values) => input.onChange({ target: { value: values.join('\n') } });
    function add() {
      const next = [...new Set([...list, draft.trim()])].filter(Boolean);
      if (next.join('\n').length > 450 || !draft.trim()) return;
      update(next);
      set('');
    }
    return h(
      'div',
      {},
      h(
        'div',
        { className: 'bd-tags' },
        ...list.map((area, i) =>
          button(area + ' \u00d7', () => update(list.filter((_, j) => i !== j)), 'bd-chip', {
            'aria-label': t('Remove') + ' ' + area,
            key: i,
          }),
        ),
      ),
      h('input', {
        ...input,
        placeholder: t('Enter an area and press Enter'),
        maxLength: Math.min(100, Math.max(0, 450 - input.value.length - (list.length ? 1 : 0))),
        value: draft,
        onChange: (e) => set(e.target.value),
        onBlur: add,
        onKeyDown: (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            add();
          }
        },
      }),
    );
  }
  function parseHours(hours) {
    const days = weekdays.map(() => []);
    if (!hours || hours === 'inherit' || hours === config.always) return days;
    const legacy = /^Monday to Friday[:,] (\d\d:\d\d)[\u2013-](\d\d:\d\d)$/.exec(hours);
    if (legacy) hours = 'Mo-Fr ' + legacy[1] + '-' + legacy[2];
    for (const line of hours.split(/\r?\n/)) {
      const match = /^([A-Z][a-z])(?:-([A-Z][a-z]))? (\d\d:\d\d)-(\d\d:\d\d)$/.exec(line);
      if (
        !match ||
        !/^([01]\d|2[0-3]):[0-5]\d$/.test(match[3]) ||
        !/^([01]\d|2[0-3]):[0-5]\d$/.test(match[4])
      )
        return null;
      const first = weekdays.indexOf(match[1]),
        last = weekdays.indexOf(match[2] || match[1]);
      if (first < 0 || last < first) return null;
      for (let i = first; i <= last; i++) days[i].push([match[3], match[4]]);
    }
    return days;
  }
  function schedule(hours = '') {
    const days = parseHours(hours);
    const mode = !hours
      ? 'hide'
      : hours === 'inherit'
        ? 'inherit'
        : hours === config.always
          ? 'always'
          : days
            ? 'week'
            : 'legacy';
    return {
      mode,
      days: mode === 'week' ? days : weekdays.map((_, i) => (i < 5 ? [['09:00', '17:00']] : [])),
      legacy: hours,
    };
  }
  function serialize({ mode, days, legacy }) {
    if (mode !== 'week') return { hide: '', inherit: 'inherit', always: config.always, legacy }[mode];
    const lines = [];
    for (let i = 0; i < 7; i++) {
      const first = i;
      while (i < 6 && JSON.stringify(days[i + 1]) === JSON.stringify(days[first])) i++;
      for (const pair of days[first])
        lines.push(weekdays[first] + (i > first ? '-' + weekdays[i] : '') + ' ' + pair.join('-'));
    }
    return lines.join('\n');
  }
  function hoursError({ mode, days }) {
    if (mode !== 'week') return '';
    const ranges = [];
    const mins = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3));
    for (const [i, pairs] of days.entries())
      for (const [a, b] of pairs) {
        if (!a || !b || a === b) return labels[i] + ': ' + t('Choose different opening and closing times.');
        const start = i * 1440 + mins(a),
          end = i * 1440 + mins(b) + (b < a ? 1440 : 0);
        ranges.push([start, end]);
        if (end > 10080) ranges.push([0, end - 10080]);
      }
    if (!ranges.length) return t('Open at least one day or choose Hide hours.');
    ranges.sort((a, b) => a[0] - b[0]);
    return ranges.some(([start], i) => i && start < ranges[i - 1][1])
      ? t('Opening periods overlap. Check overnight hours too.')
      : '';
  }
  function summary(item) {
    const value = serialize(item.schedule);
    if (!value) return t('Hours hidden');
    if (value === 'inherit') return t('Same hours as main office');
    if (value === config.always) return t('Open 24/7');
    if (item.schedule.mode === 'legacy') return value;
    return value
      .split('\n')
      .map((line) =>
        line
          .replace(/\b(Mo|Tu|We|Th|Fr|Sa|Su)\b/g, (d) => labels[weekdays.indexOf(d)].slice(0, 3))
          .replaceAll('-', '\u2013'),
      )
      .join(', ');
  }
  // Keep an unrecognised description intact until the editor chooses a new schedule.
  function newId() {
    return 's-' + Array.from(crypto.getRandomValues(new Uint32Array(3)), n => n.toString(36)).join('-');
  }
  function prepare(data, branch = true) {
    const calendar = data.calendar || { id: branch ? newId() : 'main', label: '', services: [], exceptions: [] };
    const services = calendar.services.map(row => ({ ...row, schedule: schedule(row.hours) }));
    const [lat = '', lng = ''] = (data.coordinates || '').split(',').map((s) => s.trim());
    return { ...data, calendar: { ...calendar, services }, lat, lng, schedule: schedule(data.hours) };
  }
  function submitData({ schedule, lat, lng, calendar, ...data }) {
    const services = calendar.services.map(({ id, label, schedule }) => ({ id, label, hours: serialize(schedule) }));
    if (calendar.id !== 'main' || calendar.label || services.length || calendar.exceptions.length || config.business.calendar)
      data.calendar = { ...calendar, services };
    return { ...data, coordinates: lat || lng ? lat + ', ' + lng : '', hours: serialize(schedule) };
  }

  function App() {
    const make = (data) => [prepare(data, false), ...(data.branches || []).map(row => prepare(row))];
    const [items, setItems] = useState(() => make(config.business));
    const [copyFrom, setCopyFrom] = useState(0);
    const [service, setService] = useState('primary');
    const [tab, select] = useState(0),
      [location, choose] = useState(0),
      [expanded, expand] = useState(-1);
    const [form, setForm] = useState(config.form),
      [dirty, mark] = useState(false),
      [saving, busy] = useState(false);
    const [error, warn] = useState(null),
      [saved, success] = useState(false);
    const notice = useRef(null);
    useEffect(() => {
      const leave = (e) => {
        e.preventDefault();
        e.returnValue = '';
      };
      if (dirty) window.addEventListener('beforeunload', leave);
      return () => window.removeEventListener('beforeunload', leave);
    }, [dirty]);
    useEffect(() => {
      if (!error) return;
      const el = document.getElementById(error.id);
      if (el) {
        el.closest('details')?.setAttribute('open', '');
        el.focus();
        el.scrollIntoView({ block: 'center' });
      } else notice.current?.focus();
    }, [error]);
    function change() {
      mark(true);
      success(false);
      warn(null);
    }
    function patch(i, changes) {
      change();
      setItems((prev) => prev.map((v, j) => (j === i ? { ...v, ...changes } : v)));
    }
    function go(i) {
      select(i);
      window.scrollTo(0, 0);
    }
    function editHours(i) {
      setService('primary');
      choose(i);
      go(2);
    }
    function fail(key, i, message) {
      if (key === 'coordinates') key = 'lat';
      const target =
        key === 'hours'
          ? 2
          : i || key === 'lat' || key === 'lng'
            ? 1
            : panels.findIndex((p) => p.includes(key));
      if (target >= 0) select(target);
      if (target === 2) { choose(i); setService('primary'); }
      else if (target === 1) expand(i);
      warn({ id: 'bd-' + i + '-' + key, message });
    }
    const invalid = (id) => error?.id === id;
    const feedback = (id) =>
      invalid(id) && h('p', { className: 'bd-error', id: id + '-error' }, error.message);
    function actionFields() {
      const data = items[0], rows = data.actions || [];
      const replace = actions => patch(0, { actions });
      const types = { enquiry: 'Enquiry form', phone: 'Telephone', email: 'Email', directions: 'Directions',
        page: 'Published page', anchor: 'On-page anchor', reservation: 'Reservation information page', booking: 'Booking (Reservations settings)', external: 'Approved external link' };
      return card('Customer actions', 'admin-links',
        h('p', {}, t('The first two actions fill the primary and secondary positions. Named blocks follow the same action even when you move it.')),
        data.actions === undefined && h('p', {}, t('Automatic contact button in use. Add an action to replace it.')),
        h('div', { id: 'bd-0-actions', tabIndex: -1 }, feedback('bd-0-actions')),
        ...rows.map((row, i) => {
          const update = changes => replace(rows.map(r => r === row ? { ...r, ...changes } : r));
          const input = (label, key, options) => {
            const id = 'bd-action-' + row.id + '-' + key;
            const props = { id, value: row[key] || '', onChange: e => update({ [key]: e.target.value,
              ...(key === 'type' ? { target: '' } : {}) }) };
            return h('div', { className: 'bd-field' }, h('label', { htmlFor: id }, t(label)), options
              ? h('select', props, ...Object.entries(options).map(option))
              : h('input', { ...props, type: 'text', maxLength: key === 'label' ? 70 : 300 }));
          };
          const path = ['page','reservation'].includes(row.type);
          const choices = path ? config.paths : Object.fromEntries(config.approved.map(url => [url, url]));
          const missing = (path || row.type === 'external') && !Object.hasOwn(choices, row.target);
          return h('fieldset', { key: row.id, className: 'bd-calendar' },
            h('legend', {}, t(['Primary','Secondary'][i] || 'Additional') + ' - ' + row.id),
            grid(input('Button text', 'label'), input('Destination', 'type', types)),
            grid(input('Icon', 'icon', { '': 'None', arrow: 'Arrow', mail: 'Envelope', phone: 'Telephone', pin: 'Location' }),
              row.type === 'anchor' ? input('Anchor including #', 'target') :
              (path || row.type === 'external') && input('Link to', 'target',
                { '': t('Choose destination'), ...choices, ...(row.target && missing ? { [row.target]: row.target } : {}) })),
            (missing || (['phone','email'].includes(row.type) && !data[row.type]) ||
              (row.type === 'directions' && !data.travel && !data.directions)) &&
              h('p', {}, t('Hidden until you supply the public details or select an available destination.')),
            row.type === 'enquiry' && h('p', {}, t('Requires a contact page containing the active enquiry form and a published privacy notice.')),
            i > 0 && button(t('Move up'), () => replace([...rows.slice(0,i-1), row, rows[i-1], ...rows.slice(i+1)])),
            button(t('Remove action'), () => replace(rows.filter(r => r !== row))));
        }),
        rows.length < 8 && button(t('Add action'), () => replace([...rows, { id: newId(), label: '', type: 'enquiry' }])),
        !rows.length && data.actions === undefined && button(t('Hide automatic button'), () => replace([])),
        field('travel'), grid(field('accessibility_page'), field('disclaimer')));
    }
    function typeFields() {
      const primary = items[0].local_type;
      if (!primary || primary === 'LocalBusiness') return null;
      const selected = items[0].additional_types || [];
      const id = 'bd-0-additional_types';
      const available = groups.map(([category, rows]) => [
        category,
        rows.filter(([code]) => code !== primary && code !== 'LocalBusiness' && !selected.includes(code)),
      ]);
      return h(
        'div',
        { className: 'bd-field' },
        h(
          'div',
          { className: 'bd-label' },
          h('label', { id: id + '-label', htmlFor: id }, t('Additional business types')),
          h(Hint, {
            id: id + '-help',
            text: 'Optional. Add only types that describe the business itself. They also apply to its branches.',
          }),
        ),
        h(Choices, {
          input: {
            id,
            value: '',
            onChange: (e) => {
              if (e.target.value) patch(0, { additional_types: [...selected, e.target.value] });
            },
          },
          items: available,
          categorized: true,
          empty: 'Add a business type',
        }),
        feedback(id),
        ...selected.map((code) =>
          h(
            'div',
            { key: code, className: 'bd-type-row' },
            button(
              (config.types[code]?.label || code) + ' \u00d7',
              () => patch(0, { additional_types: selected.filter((v) => v !== code) }),
              'bd-chip',
              { 'aria-label': t('Remove') + ' ' + (config.types[code]?.label || code) },
            ),
            definition(code),
          ),
        ),
      );
    }
    function field(key, i = 0, custom) {
      const id = 'bd-' + i + '-' + key;
      const [label, type, max, hint] = config.fields[key] || [key, 'text', 24];
      const value = items[i][key] ?? '';
      const title = custom || label;
      const input = {
        id,
        value,
        onChange: (e) => {
          const choice = e.target.value;
          const updates = { [key]: choice };
          if (key === 'local_type')
            updates.additional_types =
              !choice || choice === 'LocalBusiness'
                ? []
                : (items[i].additional_types || []).filter((v) => v !== choice);
          patch(i, updates);
        },
        'aria-invalid': invalid(id) || undefined,
        'aria-describedby': invalid(id) ? id + '-error' : undefined,
      };
      const geo = ['lat', 'lng'].includes(key);
      const tip = help[key] || (key === 'lat' ? help.coordinates : hint);
      let control;
      if (key === 'local_type')
        control = h(Choices, {
          input,
          items: groups,
          categorized: true,
          empty: 'Online business / no public premises',
        });
      else if (key.endsWith('country'))
        control = h(Choices, { input, items: countries, empty: 'Choose a country' });
      else if (type === 'page')
        control = h(
          'select',
          input,
          option(['', t(key === 'contact_page' ? 'No contact page' : 'No page')]),
          ...Object.entries(config.pages).map(option),
        );
      else if (key === 'areas') control = h(Areas, { input });
      else if (geo)
        control = h('input', {
          ...input,
          type: 'number',
          min: key === 'lat' ? -90 : -180,
          max: key === 'lat' ? 90 : 180,
          step: 'any',
          inputMode: 'decimal',
        });
      else if (type === 'textarea' || (key === 'address' && (value.length > 200 || /[\r\n]/.test(value))))
        control = h('textarea', { ...input, rows: 3, maxLength: Math.max(max, value.length) });
      else
        control = h('input', {
          ...input,
          type: type === 'phone' ? 'tel' : key === 'address' ? 'text' : type,
          maxLength: key === 'address' ? 200 : max,
          list: key === 'jurisdiction' ? 'bd-places' : undefined,
          autoComplete: 'off',
        });
      return h(
        'div',
        { className: 'bd-field bd-' + key, key: id },
        h(
          'div',
          { className: 'bd-label' },
          h('label', { htmlFor: id, id: id + '-label' }, title),
          tip && h(Hint, { text: tip, id: id + '-help' }),
        ),
        control,
        key === 'local_type' && value && definition(value),
        feedback(id),
        ['summary', 'disclosure'].includes(key) && h('small', {}, value.length + ' / ' + max),
      );
    }
    function address(i) {
      return h(
        'div',
        {},
        grid(field('address', i, t('Street address')), field('address2', i)),
        grid(field('town', i), field('region', i)),
        grid(field('postcode', i, t('Postcode')), field('country', i, t('Country'))),
        h(
          'details',
          {},
          h('summary', {}, t('Map coordinates')),
          grid(field('lat', i, t('Latitude')), field('lng', i, t('Longitude'))),
        ),
      );
    }
    function place(item, i) {
      const open = expanded === i;
      const name = i ? item.name || t('New branch') : t('Main office');
      const sub = [item.town, item.address, item.postcode].filter(Boolean).join(', ');
      return h(
        'section',
        { className: 'sme-card bd-card bd-place', key: i },
        button(
          h(
            'span',
            { className: 'bd-row' },
            icon('location-alt'),
            h(
              'span',
              {},
              h('strong', {}, name),
              h('span', { className: 'bd-muted' }, [sub, summary(item)].filter(Boolean).join('  \u00b7  ')),
            ),
            icon(open ? 'arrow-up-alt2' : 'arrow-down-alt2'),
          ),
          () => expand(open ? -1 : i),
          'bd-toggle',
          { 'aria-expanded': open },
        ),
        open &&
          h(
            'div',
            { className: 'bd-body' },
            i > 0 && grid(field('name', i, t('Branch name')), field('phone', i, t('Branch telephone'))),
            address(i),
            field('directions', i),
            h('hr'),
            h('strong', {}, i ? t('Branch hours') : t('Opening hours')),
            i > 0 &&
              radio(
                'branch-' + i,
                [
                  ['inherit', 'Same hours as main office'],
                  ['custom', 'Custom hours'],
                  ['hide', 'Hide hours'],
                ],
                ['inherit', 'hide'].includes(item.schedule.mode) ? item.schedule.mode : 'custom',
                (mode) =>
                  patch(i, { schedule: { ...item.schedule, mode: mode === 'custom' ? 'week' : mode } }),
              ),
            h(
              'p',
              {},
              summary(item),
              ' ',
              button(t('Edit hours'), () => editHours(i), 'bd-link'),
            ),
            i > 0 &&
              button(
                t('Remove branch'),
                () => {
                  if (!window.confirm(t('Remove this branch when you save changes?'))) return;
                  change();
                  setItems(items.filter((_, j) => j !== i));
                  setService('primary');
                  choose(0);
                  expand(-1);
                },
                'bd-link bd-remove',
              ),
          ),
      );
    }
    function hours() {
      const i = location,
        place = items[i],
        { calendar } = place,
        { services, exceptions } = calendar,
        selected = services.find(row => row.id === service),
        item = selected || place,
        { mode, days, legacy } = item.schedule;
      const revise = changes => patch(i, { calendar: { ...calendar, ...changes } });
      const edit = changes => revise({ services: services.map(row => row === selected ? { ...row, ...changes } : row) });
      const update = changes => {
        const schedule = { ...item.schedule, ...changes };
        if (selected) edit({ schedule });
        else patch(i, { schedule });
      };
      const choices = [['primary', (calendar.label || t('Opening hours')) + ' · ' + t('Primary')],
        ...services.map(row => [row.id, row.label || t('New schedule')])];
      const control = (label, value, onChange, options, props = {}) => {
        const attrs = { value, onChange: e => onChange(e.target.value), ...props };
        return h('label', {}, t(label), options ? h('select', attrs, ...options.map(option)) : h('input', attrs));
      };
      const day = (d, pairs) => update({ days: days.map((old, j) => (d === j ? pairs : old)) });
      const modes = [
        ...(i && !selected ? [['inherit', 'Same hours as main office']] : []),
        ['hide', 'Hide hours'],
        ['always', 'Open 24/7'],
        ['week', 'Weekly schedule'],
      ];
      if (legacy && !parseHours(legacy)) modes.push(['legacy', 'Keep previous hours']);
      return card(
        'Weekly opening hours',
        'clock',
        h('label', { htmlFor: 'bd-location' }, t('Location')),
        h(
          'select',
          { id: 'bd-location', value: i, onChange: (e) => { setService('primary'); choose(Number(e.target.value)); } },
          ...items.map((p, j) =>
            option([
              j,
              j
                ? p.name || t('New branch') + ' ' + j
                : [p.town, t('Main office')].filter(Boolean).join(' \u00b7 '),
            ]),
          ),
        ),
        h('p', {}, t('Site timezone'), ' · ', config.zone),
        h('div', { className: 'bd-calendar' },
          services.length > 0 && control('Schedule', selected?.id || 'primary', setService, choices),
          control('Schedule name', selected ? selected.label : calendar.label,
            label => selected ? edit({ label }) : revise({ label }), null, { maxLength: 60, placeholder: t('Opening hours') }),
          button(t('Add schedule'), () => {
            const id = newId();
            revise({ services: [...services, { id, label: '', schedule: schedule('') }] });
            setService(id);
          }, 'bd-link', { disabled: services.length >= 7 }),
          selected && button(t('Remove schedule'), () => {
            revise({ services: services.filter(row => row !== selected) });
            setService('primary');
          }, 'bd-link', { disabled: exceptions.some(row => row.target === service) }),
        ),
        selected && h('p', {}, t('Name this service and choose its hours. Remove its special dates before removing the schedule.')),
        radio('mode', modes, mode, (mode) => update({ mode })),
        mode === 'legacy' && h('p', {}, legacy),
        mode === 'inherit' && h('p', {}, summary(items[0])),
        mode === 'hide' && h('p', {}, t('No hours will appear on your site or in structured data.')),
        mode === 'week' &&
          h(
            'div',
            {},
            button(
              t('Copy Monday to weekdays'),
              () => update({ days: days.map((d, j) => (j < 5 ? days[0] : d)) }),
              'bd-link',
            ),
            h('div', { className: 'bd-calendar' },
              control('Copy from', copyFrom, value => setCopyFrom(Number(value)), labels.map((label, i) => [i, label])),
              control('Copy to', '', value => {
                if (value !== '') day(Number(value), days[copyFrom]);
              }, [['', t('Choose a day')], ...labels.map((label, i) => [i, label]).filter(([i]) => i !== copyFrom)])),
            h(
              'div',
              { className: 'bd-week' },
              h(
                'div',
                { className: 'bd-week-head', 'aria-hidden': true },
                h('span', {}, t('Day')),
                h('span', {}, t('Status')),
                h('div', { className: 'bd-pair' }, h('span', {}, t('Opens')), h('span', {}, t('Closes'))),
              ),
              ...days.map((pairs, d) =>
                h(
                  'div',
                  { className: 'bd-day', key: d },
                  h('strong', {}, labels[d]),
                  h(
                    'label',
                    {},
                    h('input', {
                      type: 'checkbox',
                      role: 'switch',
                      className: 'sme-toggle',
                      'aria-label': labels[d],
                      checked: !!pairs.length,
                      onChange: (e) => day(d, e.target.checked ? [['09:00', '17:00']] : []),
                    }),
                    pairs.length ? t('Open') : t('Closed'),
                  ),
                  h(
                    'div',
                    {},
                    ...pairs.map((pair, j) =>
                      h(
                        'div',
                        { className: 'bd-pair', key: j },
                        ...pair.map((value, k) =>
                          h(
                            'label',
                            { key: k },
                            h('span', {}, k ? t('Closes') : t('Opens')),
                            h('input', {
                              type: 'time',
                              step: 60,
                              value,
                              'aria-label': labels[d] + ' ' + (k ? t('closes') : t('opens')) + ' ' + (j + 1),
                              onChange: (e) =>
                                day(
                                  d,
                                  pairs.map((p, m) =>
                                    m !== j ? p : pair.map((v, n) => (k === n ? e.target.value : v)),
                                  ),
                                ),
                            }),
                          ),
                        ),
                        j === 0
                          ? button('+', () => day(d, [...pairs, ['', '']]), 'bd-link', {
                              'aria-label': t('Add interval') + ' ' + labels[d],
                              disabled: pairs.length >= 4,
                            })
                          : button(
                              '\u00d7',
                              () =>
                                day(
                                  d,
                                  pairs.filter((_, m) => m !== j),
                                ),
                              'bd-link',
                              { 'aria-label': t('Remove interval') + ' ' + labels[d] + ' ' + (j + 1) },
                            ),
                        pair[1] && pair[1] < pair[0] && h('small', {}, t('Next day')),
                      ),
                    ),
                  ),
                ),
              ),
            ),
            h(
              'p',
              { className: 'bd-muted' },
              t('Use local times. Closing earlier than opening means the next day.'),
            ),
          ),
        h('h3', {}, t('Special dates and suspensions')),
        h('p', {}, t('End dates are inclusive. Leave the end blank for a single day or an indefinite suspension. Special hours replace the entire day, including overnight carry-in.')),
        ...exceptions.map((row, index) => {
          const changeRow = changes => revise({ exceptions: exceptions.map(old => old === row ? { ...row, ...changes } : old) });
          const field = (key, label, type, maxLength) =>
            control(label, row[key], value => changeRow({ [key]: value }), null, { type, maxLength });
          return h('fieldset', { className: 'bd-calendar', key: index },
            h('legend', {}, t('Exception'), ' ', index + 1),
            control('Applies to', row.target, target => changeRow({ target }), [['all', t('All schedules here')], ...choices]),
            control('Change', row.kind, kind => changeRow({ kind, hours: '' }),
              [['closed', t('Closed')], ['replace', t('Special hours')], ['pause', t('Suspend service')]]),
            field('from', 'Start date', 'date'), field('to', 'End date', 'date'),
            row.kind === 'replace' && field('hours', 'Periods (12:00-14:00,17:00-21:00)', 'text', 60),
            field('reason', 'Public reason (optional)', 'text', 150),
            button(t('Remove exception'), () => revise({ exceptions: exceptions.filter(old => old !== row) }), 'bd-link'));
        }),
        button(t('Add exception'), () => revise({ exceptions: [...exceptions,
          { target: selected?.id || 'primary', kind: 'closed', from: '', to: '', reason: '', hours: '' }] }),
          'bd-link', { disabled: exceptions.length >= 64 }),
        feedback('bd-' + i + '-hours'),
        i > 0 &&
          button(
            t('Back to branch'),
            () => {
              expand(i);
              go(1);
            },
            'bd-link',
          ),
      );
    }

    async function save(e) {
      e.preventDefault();
      const [business, ...branches] = items.map(submitData);
      business.branches = branches;
      for (const [i, row] of [business, ...branches].entries()) {
        const problem = hoursError(items[i].schedule);
        if (problem) return fail('hours', i, problem);
        for (const service of items[i].calendar.services) {
          const error = hoursError(service.schedule) || (!service.label.trim() && t('Enter a schedule name.'));
          if (error) {
            fail('hours', i, error);
            setService(service.id);
            return;
          }
        }
        if (i || row.local_type)
          for (const key of ['name', 'address', 'town', 'postcode', 'country']) {
            if (!row[key]?.trim()) return fail(key, i, t('Required for a public location.'));
          }
        if (
          row.address &&
          row.address.length > 200 &&
          row.address !== config.business.address &&
          !config.business.branches?.some((b) => b.address === row.address)
        )
          return fail('address', i, t('Use up to 200 characters. Move remaining details to address line 2.'));
        if (row.areas && row.areas.split(/\r?\n/).some((area) => area.length > 100))
          return fail('areas', i, t('Each service area can contain up to 100 characters.'));
        if (row.coordinates) {
          for (const [key, limit] of [
            ['lat', 90],
            ['lng', 180],
          ]) {
            const n = items[i][key];
            if (!/^-?\d+(\.\d+)?$/.test(n) || Math.abs(Number(n)) > limit)
              return fail(
                key,
                i,
                t('Enter a decimal between') + ' -' + limit + ' ' + t('and') + ' ' + limit + '.',
              );
          }
        }
        for (const key of ['phone', 'email', 'directions', 'profile', 'instagram', 'linkedin', 'facebook']) {
          const v = row[key]?.trim();
          if (!v) continue;
          if (key === 'phone') {
            const count = v.replace(/\D/g, '').length;
            if (!/^\+?\d[\d .()-]*$/.test(v) || count < 5 || count > 15)
              return fail(key, i, t('Use 5 to 15 digits and an optional leading +.'));
          } else if (key === 'email') {
            if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v)) return fail(key, i, t('Enter a valid email address.'));
          } else {
            try {
              const url = new URL(v);
              if (url.protocol !== 'https:' || url.username || url.password) throw Error();
            } catch {
              return fail(key, i, t('Enter an HTTPS link without a username or password.'));
            }
          }
        }
      }
      busy(true);
      try {
        const result = await fetch(locationURL, {
          method: 'POST',
          body: new URLSearchParams({
            sme_save_business: '1',
            sme_nonce: config.nonce,
            business_json: JSON.stringify({ business, form }),
          }),
        });
        const { success: ok, data } = await result.json();
        if (!ok) {
          const field = data.field;
          return fail(field?.key || field, field?.index === undefined ? 0 : field.index + 1, data.message);
        }
        config.business = data;
        setItems(make(data));
        warn(null);
        mark(false);
        success(true);
      } catch {
        fail('', 0, t('Save failed. Check your connection or sign in again. Your edits are still here.'));
      } finally {
        busy(false);
      }
    }
    return h(
      'form',
      { onSubmit: save, noValidate: true },
      h(
        'div',
        { className: 'sme-heading' },
        h(
          'div',
          {},
          h('span', { className: 'sme-site' }, root.dataset.site),
          h('h1', {}, t('Business details')),
          h('p', {}, t('Manage the information customers see across your website.')),
        ),
        h(
          'button',
          { className: 'button button-primary', disabled: saving },
          saving ? t('Saving...') : t('Save changes'),
        ),
      ),
      h(
        'nav',
        { className: 'sme-nav', 'aria-label': t('Settings sections') },
        ...tabs.map((label, i) =>
          button(t(label), () => go(i), 'bd-tab', { key: i, 'aria-current': i === tab ? 'page' : undefined }),
        ),
      ),
      (error || saved) &&
        h(
          'div',
          { ref: notice, tabIndex: -1, role: 'status', className: 'bd-notice ' + (error ? 'bd-bad' : '') },
          error ? error.message : t('Changes saved.'),
        ),
      h(
        'fieldset',
        { disabled: saving },
        tab === 0 &&
          card(
            'Business profile',
            'building',
            grid(field('name'), field('local_type')),
            grid(typeFields(), field('specialism')),
            field('summary'),
          ),
        tab === 0 &&
          card(
            'Public contact',
            'phone',
            grid(field('phone'), field('email')),
            grid(field('contact_page'), field('areas')),
          ),
        tab === 0 && actionFields(),
        tab === 1 &&
          h(
            'div',
            {},
            place(items[0], 0),
            h(
              'div',
              { className: 'bd-top' },
              h('h2', {}, t('Additional branches')),
              button(
                t('+ Add branch'),
                () => {
                  change();
                  expand(items.length);
                  setItems([...items, prepare({ country: items[0].country || '', hours: 'inherit' })]);
                  requestAnimationFrame(() =>
                    document.getElementById('bd-' + items.length + '-name')?.focus(),
                  );
                },
                'button',
                { disabled: items.length > 50 },
              ),
            ),
            feedback('bd-0-branches'),
            ...items.slice(1).map((item, i) => place(item, i + 1)),
          ),
        tab === 2 && hours(),
        tab === 3 &&
          card(
            'Social profiles',
            'share',
            field('profile'),
            field('instagram'),
            field('facebook'),
            field('linkedin'),
          ),
        tab === 4 &&
          card(
            'Company registration',
            'media-document',
            grid(field('legal_name'), field('jurisdiction')),
            h(
              'datalist',
              { id: 'bd-places' },
              ...['England and Wales', 'Scotland', 'Northern Ireland'].map((v) => option([v, v])),
            ),
            grid(field('company_no'), field('vat')),
            field('registered'),
            grid(field('registered_town'), field('registered_region')),
            grid(field('registered_postcode'), field('registered_country')),
            field('disclosure'),
          ),
        tab === 5 &&
          card(
            'Enquiry form',
            'email',
            h('label', { htmlFor: 'bd-0-form' }, t('Published enquiry form')),
            h(
              'select',
              {
                id: 'bd-0-form',
                value: form,
                onChange: (e) => {
                  change();
                  setForm(Number(e.target.value));
                },
              },
              option([0, t('No form selected')]),
              ...Object.entries(config.forms).map(option),
            ),
            feedback('bd-0-form'),
            h(
              'p',
              {},
              t(
                'Manage private recipients in Contact Forms. Publish a privacy notice before showing the form.',
              ),
            ),
          ),
      ),
    );
  }
  const locationURL = window.location.href;
  createRoot(root).render(h(App));
})();
