/*
 * IKS IAM simulator: decides whether an AWS request would be allowed, entirely in the fellow's browser.
 *
 * It follows AWS's single-account policy evaluation logic, simplified for learning:
 *   1. An explicit Deny in any applicable policy (identity, group, resource, permissions boundary) wins.
 *   2. Otherwise the request is allowed when an identity policy (the principal's own or its groups')
 *      or a resource policy that names the principal allows it, and the permissions boundary (if any)
 *      also allows it.
 *   3. Otherwise it is an implicit deny.
 * Not modelled: SCPs, session policies, cross-account access. A resource policy that names only the
 * account (root) delegates to IAM policies and never grants by itself.
 *
 *   IksIam.evaluate(scenario, {principal, action, resource, context}, {policies: {name: doc}}) ->
 *       {decision: 'allowed'|'explicit_deny'|'implicit_deny', by: {kind, policy, sid}|null, trace: [...], unsupported: [...]}
 *   IksIam.validatePolicy(doc) -> [error strings]
 *   IksIam.principalArn(scenario, principal)
 *   IksIam.mount(element, {scenarioUrl, storageKey})   the browser UI (see the bottom of this file)
 *
 * Scenario format: storage/app/private/curriculum-drafts/cloud-engineering/WRITING_KIT.md section 6.3.
 */
(function (root) {
  'use strict';

  const arr = (x) => (x === undefined || x === null ? [] : Array.isArray(x) ? x : [x]);

  function globRegex(pattern, ignoreCase) {
    const src = String(pattern).replace(/[.+^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*').replace(/\?/g, '.');
    return new RegExp('^' + src + '$', ignoreCase ? 'i' : '');
  }
  const globAny = (patterns, value, ignoreCase) => arr(patterns).some((p) => globRegex(p, ignoreCase).test(String(value)));

  function principalArn(scn, p) {
    return 'arn:aws:iam::' + scn.account + ':' + (p.type === 'role' ? 'role' : 'user') + '/' + p.name;
  }

  // ---- conditions -------------------------------------------------------------------------
  function ipToInt(ip) {
    const parts = String(ip).trim().split('.');
    if (parts.length !== 4 || parts.some((x) => !/^\d{1,3}$/.test(x) || +x > 255)) return null;
    return parts.reduce((n, x) => n * 256 + +x, 0);
  }
  function inCidr(ip, cidr) {
    const [net, bitsRaw] = String(cidr).split('/');
    const bits = bitsRaw === undefined ? 32 : +bitsRaw;
    const a = ipToInt(ip), b = ipToInt(net);
    if (a === null || b === null || !(bits >= 0 && bits <= 32)) return false;
    if (bits === 0) return true;
    const size = 2 ** (32 - bits);
    return Math.floor(a / size) === Math.floor(b / size);
  }
  const COMPARE = {
    StringEquals: (c, p) => c === p,
    StringNotEquals: (c, p) => c === p,
    StringEqualsIgnoreCase: (c, p) => c.toLowerCase() === p.toLowerCase(),
    StringNotEqualsIgnoreCase: (c, p) => c.toLowerCase() === p.toLowerCase(),
    StringLike: (c, p) => globRegex(p, false).test(c),
    StringNotLike: (c, p) => globRegex(p, false).test(c),
    ArnEquals: (c, p) => globRegex(p, false).test(c),
    ArnLike: (c, p) => globRegex(p, false).test(c),
    ArnNotEquals: (c, p) => globRegex(p, false).test(c),
    ArnNotLike: (c, p) => globRegex(p, false).test(c),
    Bool: (c, p) => c.toLowerCase() === p.toLowerCase(),
    IpAddress: (c, p) => inCidr(c, p),
    NotIpAddress: (c, p) => inCidr(c, p),
    NumericEquals: (c, p) => +c === +p,
    NumericNotEquals: (c, p) => +c === +p,
    NumericLessThan: (c, p) => +c < +p,
    NumericLessThanEquals: (c, p) => +c <= +p,
    NumericGreaterThan: (c, p) => +c > +p,
    NumericGreaterThanEquals: (c, p) => +c >= +p,
    DateLessThan: (c, p) => Date.parse(c) < Date.parse(p),
    DateLessThanEquals: (c, p) => Date.parse(c) <= Date.parse(p),
    DateGreaterThan: (c, p) => Date.parse(c) > Date.parse(p),
    DateGreaterThanEquals: (c, p) => Date.parse(c) >= Date.parse(p),
  };
  const NEGATED = new Set(['StringNotEquals', 'StringNotEqualsIgnoreCase', 'StringNotLike', 'ArnNotEquals', 'ArnNotLike', 'NotIpAddress', 'NumericNotEquals']);

  function contextValue(ctx, key) {
    const k = Object.keys(ctx || {}).find((x) => x.toLowerCase() === String(key).toLowerCase());
    if (k === undefined) return undefined;
    const v = ctx[k];
    return v === '' || v === null ? undefined : v;
  }

  /** {ok, unsupported[]} for a Condition block (all operators and keys must hold). */
  function conditionHolds(cond, ctx) {
    const unsupported = [];
    if (!cond) return { ok: true, unsupported };
    for (const [rawOp, keys] of Object.entries(cond)) {
      let op = rawOp, setOp = null, ifExists = false;
      const m = /^(ForAnyValue|ForAllValues):(.+)$/.exec(op);
      if (m) { setOp = m[1]; op = m[2]; }
      if (op.endsWith('IfExists')) { ifExists = true; op = op.slice(0, -8); }
      for (const [key, wanted] of Object.entries(keys || {})) {
        const raw = contextValue(ctx, key);
        if (op === 'Null') {
          const absent = raw === undefined;
          if (!arr(wanted).some((w) => String(w).toLowerCase() === String(absent))) return { ok: false, unsupported };
          continue;
        }
        const cmp = COMPARE[op];
        if (!cmp) { unsupported.push(rawOp); return { ok: false, unsupported }; }
        const negated = NEGATED.has(op);
        if (raw === undefined) {
          if (ifExists || negated || setOp === 'ForAllValues') continue;
          return { ok: false, unsupported };
        }
        const values = arr(raw).map(String);
        const policyValues = arr(wanted).map(String);
        const one = (v) => {
          const hit = policyValues.some((p) => cmp(v, p));
          return negated ? !hit : hit;
        };
        let ok;
        if (setOp === 'ForAllValues') ok = values.every(one);
        else if (setOp === 'ForAnyValue') ok = values.some(one);
        else ok = values.some(one);
        if (!ok) return { ok: false, unsupported };
      }
    }
    return { ok: true, unsupported };
  }

  // ---- statements -------------------------------------------------------------------------
  function actionMatches(st, action) {
    if (st.NotAction !== undefined) return !globAny(st.NotAction, action, true);
    return globAny(st.Action, action, true);
  }
  function resourceMatches(st, resource) {
    if (st.NotResource !== undefined) return !globAny(st.NotResource, resource, false);
    if (st.Resource === undefined) return true; // trust policies have no Resource
    return globAny(st.Resource, resource, false);
  }
  /** 'grant' when the statement names this principal, 'account' when it names only the account, false otherwise. */
  function principalMatches(st, scn, arn) {
    const check = (spec) => {
      if (spec === '*') return 'grant';
      let best = false;
      for (const [kind, vals] of Object.entries(spec || {})) {
        for (const v of arr(vals)) {
          if (kind === 'AWS') {
            if (v === '*' || globRegex(v, false).test(arn)) return 'grant';
            if (v === scn.account || v === 'arn:aws:iam::' + scn.account + ':root') best = 'account';
          }
        }
      }
      return best;
    };
    if (st.NotPrincipal !== undefined) return check(st.NotPrincipal) ? false : 'grant';
    if (st.Principal === undefined) return false;
    return check(st.Principal);
  }

  function statements(doc) {
    return arr(doc && doc.Statement);
  }

  /** Evaluate one request. overrides.policies replaces named policies (the fellow's edits). */
  function evaluate(scn, req, overrides) {
    const trace = [];
    const unsupported = new Set();
    const policies = Object.assign({}, scn.policies || {}, (overrides && overrides.policies) || {});
    const p = (scn.principals || []).find((x) => x.name === req.principal || principalArn(scn, x) === req.principal);
    if (!p) return { decision: 'implicit_deny', by: null, trace: ['Unknown principal: ' + req.principal], unsupported: [] };
    const arn = principalArn(scn, p);
    const ctx = Object.assign({ 'aws:PrincipalArn': arn, 'aws:PrincipalAccount': scn.account, 'aws:username': p.type === 'role' ? undefined : p.name }, req.context || {});
    const action = String(req.action || '').trim();
    const resource = String(req.resource || '').trim();

    const sources = [];
    const groupNames = arr(p.groups);
    for (const name of arr(p.policies)) sources.push({ kind: 'identity', policy: name, doc: policies[name] });
    for (const g of scn.groups || []) {
      if (groupNames.includes(g.name)) for (const name of arr(g.policies)) sources.push({ kind: 'group:' + g.name, policy: name, doc: policies[name] });
    }
    const resourcePolicies = [];
    for (const [rarn, doc] of Object.entries(scn.resource_policies || {})) {
      if (resource === rarn || resource.startsWith(rarn + '/') || globRegex(rarn, false).test(resource)) resourcePolicies.push({ kind: 'resource', policy: rarn, doc });
    }
    const boundary = p.boundary ? { kind: 'boundary', policy: p.boundary, doc: policies[p.boundary] } : null;

    const applies = (src, st, isResource) => {
      if (!actionMatches(st, action) || !resourceMatches(st, resource)) return false;
      let who = 'grant';
      if (isResource) { who = principalMatches(st, scn, arn); if (!who) return false; }
      const c = conditionHolds(st.Condition, ctx);
      c.unsupported.forEach((u) => unsupported.add(u));
      if (!c.ok) { trace.push(`${src.policy} ${st.Sid || '(no Sid)'}: matches, but its Condition is not met`); return false; }
      return who;
    };

    const all = sources.concat(resourcePolicies, boundary ? [boundary] : []);
    for (const src of all) {
      if (!src.doc) { trace.push(`Policy ${src.policy} not found`); continue; }
      for (const st of statements(src.doc)) {
        if (st.Effect === 'Deny' && applies(src, st, src.kind === 'resource')) {
          trace.push(`${src.policy} ${st.Sid || '(no Sid)'}: explicit Deny`);
          return { decision: 'explicit_deny', by: { kind: src.kind, policy: src.policy, sid: st.Sid || null }, trace, unsupported: [...unsupported] };
        }
      }
    }
    let allowBy = null;
    for (const src of sources) {
      if (!src.doc) continue;
      for (const st of statements(src.doc)) {
        if (st.Effect === 'Allow' && applies(src, st, false)) { allowBy = allowBy || { kind: src.kind, policy: src.policy, sid: st.Sid || null }; trace.push(`${src.policy} ${st.Sid || '(no Sid)'}: Allow`); }
      }
    }
    for (const src of resourcePolicies) {
      for (const st of statements(src.doc)) {
        if (st.Effect !== 'Allow') continue;
        const who = applies(src, st, true);
        if (who === 'grant') { allowBy = allowBy || { kind: 'resource', policy: src.policy, sid: st.Sid || null }; trace.push(`resource policy ${st.Sid || '(no Sid)'}: Allow for this principal`); }
        else if (who === 'account') trace.push(`resource policy ${st.Sid || '(no Sid)'}: names the account only, so IAM policies decide`);
      }
    }
    if (allowBy && boundary) {
      const ok = boundary.doc && statements(boundary.doc).some((st) => st.Effect === 'Allow' && applies(boundary, st, false));
      if (!ok) {
        trace.push(`Permissions boundary ${boundary.policy} does not allow ${action}`);
        return { decision: 'implicit_deny', by: { kind: 'boundary', policy: boundary.policy, sid: null }, trace, unsupported: [...unsupported] };
      }
    }
    if (allowBy) return { decision: 'allowed', by: allowBy, trace, unsupported: [...unsupported] };
    trace.push('No statement allows this request');
    return { decision: 'implicit_deny', by: null, trace, unsupported: [...unsupported] };
  }

  /** Check a trust policy: may this AWS principal (arn) or service assume the role? */
  function canAssume(scn, roleName, who) {
    const role = (scn.principals || []).find((x) => x.type === 'role' && x.name === roleName);
    if (!role || !role.trust) return false;
    let allowed = false;
    for (const st of statements(role.trust)) {
      if (!globAny(st.Action, 'sts:AssumeRole', true) && !globAny(st.Action, 'sts:AssumeRoleWithWebIdentity', true)) continue;
      const pr = st.Principal || {};
      const hit = pr === '*' || Object.values(pr).some((vals) => arr(vals).some((v) => v === '*' || globRegex(v, false).test(who.principal || '') || v === who.service));
      if (!hit) continue;
      if (!conditionHolds(st.Condition, who.context || {}).ok) continue;
      if (st.Effect === 'Deny') return false;
      if (st.Effect === 'Allow') allowed = true;
    }
    return allowed;
  }

  function validatePolicy(doc) {
    const errors = [];
    if (!doc || typeof doc !== 'object' || Array.isArray(doc)) return ['A policy must be a JSON object.'];
    if (doc.Version !== '2012-10-17') errors.push('Version should be "2012-10-17".');
    const sts = arr(doc.Statement);
    if (!sts.length) errors.push('Statement is missing.');
    sts.forEach((st, i) => {
      const n = st.Sid ? `Statement "${st.Sid}"` : `Statement ${i + 1}`;
      if (st.Effect !== 'Allow' && st.Effect !== 'Deny') errors.push(`${n}: Effect must be "Allow" or "Deny".`);
      if (st.Action === undefined && st.NotAction === undefined) errors.push(`${n}: needs Action or NotAction.`);
      for (const a of arr(st.Action).concat(arr(st.NotAction))) if (a !== '*' && !/^[a-z0-9-]+:[A-Za-z0-9*?]+$/.test(String(a))) errors.push(`${n}: "${a}" does not look like service:Action.`);
      for (const op of Object.keys(st.Condition || {})) {
        const base = op.replace(/^(ForAnyValue|ForAllValues):/, '').replace(/IfExists$/, '');
        if (base !== 'Null' && !COMPARE[base]) errors.push(`${n}: condition operator ${op} is not supported in this simulator.`);
      }
    });
    return errors;
  }

  const api = { evaluate, canAssume, validatePolicy, principalArn, conditionHolds, globRegex, inCidr };

  // ---- browser UI -------------------------------------------------------------------------
  const DECISION = {
    allowed: { label: 'Allowed', cls: 'text-emerald-300 border-emerald-500/40 bg-emerald-500/10' },
    explicit_deny: { label: 'Denied (explicit Deny)', cls: 'text-red-300 border-red-500/40 bg-red-500/10' },
    implicit_deny: { label: 'Denied (implicit: nothing allows it)', cls: 'text-amber-300 border-amber-500/40 bg-amber-500/10' },
  };
  const el = (doc, tag, attrs, text) => {
    const n = doc.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) n.setAttribute(k, v);
    if (text !== undefined) n.textContent = text;
    return n;
  };

  function mount(host, opts) {
    const doc = host.ownerDocument;
    const key = 'iks-iam:' + (opts.storageKey || opts.scenarioUrl);
    host.textContent = 'Loading the IAM lab...';
    return fetch(opts.scenarioUrl, { credentials: 'same-origin' }).then((r) => {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    }).then((scn) => {
      let saved = {};
      try { saved = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) { saved = {}; }
      if (saved.version !== scn.version) saved = { version: scn.version, edits: {}, history: [] };
      const save = () => { try { localStorage.setItem(key, JSON.stringify(saved)); } catch (e) { /* storage full or off */ } };
      host.textContent = '';
      host.className = (host.className || '') + ' iks-iam space-y-3';

      const head = el(doc, 'div', { class: 'text-sm text-dark-300' });
      head.appendChild(el(doc, 'p', { class: 'text-white font-medium' }, scn.title || 'IAM lab'));
      if (scn.description) head.appendChild(el(doc, 'p', { class: 'mt-1' }, scn.description));
      head.appendChild(el(doc, 'p', { class: 'mt-1 text-xs text-dark-400' }, 'Account ' + scn.account + '. Nothing here touches a real AWS account; your edits stay in this browser.'));
      host.appendChild(head);

      // Request form
      const form = el(doc, 'form', { class: 'grid md:grid-cols-2 gap-2 text-sm' });
      const field = (label, input) => { const w = el(doc, 'label', { class: 'block' }); w.appendChild(el(doc, 'span', { class: 'block text-xs text-dark-400 mb-1' }, label)); w.appendChild(input); form.appendChild(w); return input; };
      const inputCls = 'w-full rounded-lg bg-dark-900 border border-dark-600 px-2 py-1.5 text-white font-mono text-xs';
      const who = field('Who (principal)', el(doc, 'select', { class: inputCls, 'aria-label': 'Principal' }));
      (scn.principals || []).forEach((p) => who.appendChild(el(doc, 'option', { value: p.name }, p.name + ' (' + (p.type || 'user') + ')')));
      const listId = 'iam-' + Math.random().toString(36).slice(2);
      const mkList = (id, items) => { const dl = el(doc, 'datalist', { id }); arr(items).forEach((v) => dl.appendChild(el(doc, 'option', { value: v }))); host.appendChild(dl); };
      mkList(listId + '-a', (scn.suggest || {}).actions);
      mkList(listId + '-r', (scn.suggest || {}).resources);
      const action = field('Action (service:Action)', el(doc, 'input', { class: inputCls, list: listId + '-a', placeholder: 's3:GetObject', autocomplete: 'off', spellcheck: 'false' }));
      const resource = field('Resource (ARN)', el(doc, 'input', { class: inputCls, list: listId + '-r', placeholder: 'arn:aws:s3:::bucket/key', autocomplete: 'off', spellcheck: 'false' }));
      const ctxInputs = {};
      Object.entries((scn.suggest || {}).context || {}).forEach(([k, vals]) => {
        const s = field(k, el(doc, 'select', { class: inputCls, 'aria-label': k }));
        s.appendChild(el(doc, 'option', { value: '' }, '(not in the request)'));
        arr(vals).forEach((v) => s.appendChild(el(doc, 'option', { value: v }, v)));
        ctxInputs[k] = s;
      });
      const btn = el(doc, 'button', { type: 'submit', class: 'btn-primary text-sm md:col-span-2' }, 'Check this request');
      form.appendChild(btn);
      host.appendChild(form);

      const result = el(doc, 'div', { class: 'rounded-lg border p-3 text-sm hidden', role: 'status', 'aria-live': 'polite' });
      host.appendChild(result);

      // Policies (read, and edit where allowed)
      const pol = el(doc, 'details', { class: 'rounded-lg bg-dark-800/60 p-3 text-sm' });
      pol.appendChild(el(doc, 'summary', { class: 'cursor-pointer text-white' }, 'Policies in this account'));
      const editable = new Set(arr(scn.editable));
      const editors = {};
      const allPolicies = Object.assign({}, scn.policies || {});
      Object.entries(allPolicies).forEach(([name, docu]) => {
        const box = el(doc, 'div', { class: 'mt-3' });
        const users = (scn.principals || []).filter((p) => arr(p.policies).includes(name) || p.boundary === name).map((p) => p.name + (p.boundary === name ? ' (boundary)' : ''))
          .concat((scn.groups || []).filter((g) => arr(g.policies).includes(name)).map((g) => 'group ' + g.name));
        box.appendChild(el(doc, 'p', { class: 'text-xs text-dark-300' }, name + (users.length ? ' — attached to ' + users.join(', ') : '') + (editable.has(name) ? ' — you can edit this one' : '')));
        const ta = el(doc, 'textarea', { class: inputCls + ' h-48 mt-1', spellcheck: 'false', 'aria-label': 'Policy ' + name });
        ta.value = saved.edits[name] || JSON.stringify(docu, null, 2);
        if (!editable.has(name)) ta.setAttribute('readonly', 'readonly');
        box.appendChild(ta);
        if (editable.has(name)) {
          const msg = el(doc, 'p', { class: 'text-xs mt-1 text-dark-400' });
          const reset = el(doc, 'button', { type: 'button', class: 'text-xs underline text-dark-300 ml-2' }, 'Reset to the original');
          reset.addEventListener('click', () => { ta.value = JSON.stringify(docu, null, 2); delete saved.edits[name]; save(); msg.textContent = 'Back to the original policy.'; });
          ta.addEventListener('input', () => {
            let parsed = null;
            try { parsed = JSON.parse(ta.value); } catch (e) { msg.textContent = 'Not valid JSON yet: ' + e.message; return; }
            const errs = validatePolicy(parsed);
            msg.textContent = errs.length ? errs.join(' ') : 'Valid policy. Your version is used for the next check.';
            if (!errs.length) { saved.edits[name] = ta.value; save(); }
          });
          box.appendChild(msg);
          box.appendChild(reset);
          editors[name] = ta;
        }
        pol.appendChild(box);
      });
      Object.entries(scn.resource_policies || {}).forEach(([rarn, docu]) => {
        const box = el(doc, 'div', { class: 'mt-3' });
        box.appendChild(el(doc, 'p', { class: 'text-xs text-dark-300' }, 'Resource policy on ' + rarn));
        const pre = el(doc, 'pre', { class: 'text-xs bg-dark-900 rounded p-2 overflow-x-auto' }, JSON.stringify(docu, null, 2));
        box.appendChild(pre);
        pol.appendChild(box);
      });
      host.appendChild(pol);

      const hist = el(doc, 'details', { class: 'rounded-lg bg-dark-800/60 p-3 text-xs' });
      hist.appendChild(el(doc, 'summary', { class: 'cursor-pointer text-white text-sm' }, 'Your checks (copy them into your ticket note)'));
      const histList = el(doc, 'ol', { class: 'list-decimal ml-5 mt-2 space-y-1 font-mono' });
      hist.appendChild(histList);
      host.appendChild(hist);
      const renderHistory = () => {
        histList.textContent = '';
        saved.history.slice(-50).forEach((h) => histList.appendChild(el(doc, 'li', {}, `${h.principal} ${h.action} ${h.resource} -> ${DECISION[h.decision].label}${h.sid ? ' [' + h.sid + ']' : ''}`)));
      };
      renderHistory();

      form.addEventListener('submit', (ev) => {
        ev.preventDefault();
        const edits = {};
        Object.entries(saved.edits).forEach(([n, txt]) => { try { edits[n] = JSON.parse(txt); } catch (e) { /* ignore broken edits */ } });
        const context = {};
        Object.entries(ctxInputs).forEach(([k, s]) => { if (s.value !== '') context[k] = s.value; });
        if (!action.value.trim() || !resource.value.trim()) { result.className = 'rounded-lg border p-3 text-sm text-dark-200 border-dark-600'; result.textContent = 'Type an action and a resource first.'; return; }
        const out = evaluate(scn, { principal: who.value, action: action.value, resource: resource.value, context }, { policies: edits });
        const d = DECISION[out.decision];
        result.className = 'rounded-lg border p-3 text-sm ' + d.cls;
        result.textContent = '';
        result.appendChild(el(doc, 'p', { class: 'font-semibold' }, d.label));
        if (out.by) result.appendChild(el(doc, 'p', { class: 'text-xs mt-1' }, 'Decided by: ' + out.by.policy + (out.by.sid ? ', statement ' + out.by.sid : '') + ' (' + out.by.kind + ')'));
        const ul = el(doc, 'ul', { class: 'text-xs mt-2 list-disc ml-5 text-dark-200' });
        out.trace.forEach((t) => ul.appendChild(el(doc, 'li', {}, t)));
        result.appendChild(ul);
        if (out.unsupported.length) result.appendChild(el(doc, 'p', { class: 'text-xs mt-2' }, 'Note: this simulator does not support ' + out.unsupported.join(', ') + '.'));
        saved.history.push({ principal: who.value, action: action.value.trim(), resource: resource.value.trim(), decision: out.decision, sid: out.by && out.by.sid });
        saved.history = saved.history.slice(-200);
        save();
        renderHistory();
      });

      return {
        /** Put a policy from the lesson into the first editable policy (or the named one) and open it. */
        loadPolicy(text, name) {
          const target = name && editors[name] ? name : Object.keys(editors)[0];
          if (!target) return false;
          pol.open = true;
          editors[target].value = String(text).trim();
          editors[target].dispatchEvent(new Event('input'));
          editors[target].scrollIntoView({ behavior: 'smooth', block: 'center' });
          return true;
        },
      };
    }).catch((e) => { host.textContent = 'The IAM lab could not load (' + e.message + '). Refresh the page to try again.'; return null; });
  }
  api.mount = mount;

  root.IksIam = api;
})(typeof globalThis !== 'undefined' ? globalThis : this);
