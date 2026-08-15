import { describe, expect, it } from 'vitest'

import {
  createAuditView,
  createSubjectRenderer,
  defaultSubjectFallback,
  formatValue,
  isSubjectRef,
  nestedParts,
  payloadRows,
  str,
  summarizePayload,
} from '../src/index'
import type { ReadSubjectRef } from '../src/index'

const renderSubject = createSubjectRenderer({
  Permission: (parts) => `${str(parts, 'system', '?')} / ${str(parts, 'name', '?')}`,
  GrantRequest: (parts, render) =>
    `${render('Permission', nestedParts(parts, 'permission'))} [${str(parts, 'resource', '?')}]`,
})

describe('audit payload presentation', () => {
  it('formats scalars, dates and nulls', () => {
    expect(formatValue(null)).toBe('—')
    expect(formatValue(true)).toBe('yes')
    expect(formatValue('plain text')).toBe('plain text')
    // Dates localise; just assert it no longer looks like ISO.
    expect(formatValue('2026-08-03T09:00:00+10:00')).not.toContain('T')
  })

  it('reads [old, new] pairs only on transition actions', () => {
    const updated = payloadRows({ state: ['requested', 'approved'] }, 'approved')
    expect(updated).toEqual([{ field: 'state', from: 'requested', to: 'approved' }])

    // A plain array in a creation snapshot is data, not a transition.
    const created = payloadRows({ tags: ['laptop', 'm3'] }, 'created')
    expect(created).toEqual([{ field: 'tags', from: null, to: 'laptop, m3' }])
  })

  it('summarises the most telling fields and counts the rest', () => {
    const summary = summarizePayload(
      {
        department: 'Finance',
        name: 'Dana Whitlam',
        jobTitle: 'Analyst',
        startDate: '2026-01-05',
      },
      'created',
    )
    expect(summary.startsWith('name: Dana Whitlam')).toBe(true)
    expect(summary).toContain('+2 more')
  })

  it('shows transitions as from → to in summaries', () => {
    expect(summarizePayload({ active: [true, false] }, 'updated')).toBe(
      'active: yes → no',
    )
  })

  it('renders collection changes as separate added/removed rows', () => {
    const rows = payloadRows(
      {
        domains: {
          added: [{ id: '1', type: 'Domain', parts: { name: 'Campus' } }],
          removed: [{ id: '2', type: 'Domain', parts: { name: 'Lab' } }],
        },
      },
      'updated',
    )
    expect(rows).toEqual([
      { field: 'domains', from: null, to: '+Domain: Campus' },
      { field: 'domains', from: null, to: '-Domain: Lab' },
    ])

    // One-sided changes yield a single row.
    expect(
      payloadRows(
        { domains: { added: [], removed: [{ id: '2', type: 'Domain', parts: { name: 'Lab' } }] } },
        'updated',
      ),
    ).toEqual([{ field: 'domains', from: null, to: '-Domain: Lab' }])
  })

  it('summarises a collection change as one chips-like part', () => {
    const summary = summarizePayload(
      {
        domains: {
          added: [{ id: '1', type: 'Domain', parts: { name: 'Campus' } }],
          removed: [{ id: '2', type: 'Domain', parts: { name: 'Lab' } }],
        },
      },
      'updated',
    )
    expect(summary).toBe('domains: +Domain: Campus, -Domain: Lab')
  })

  it('does not mistake plain objects or pairs for collection changes', () => {
    // Exactly-two-keys guard: an object with extra keys stays formatted.
    const rows = payloadRows({ detail: { added: [], removed: [], other: 1 } }, 'updated')
    expect(rows[0]?.to).toContain('{')
  })

  it('lets a caller-supplied priority list beat the default ranking', () => {
    const payload = { note: 'relabelled', assetTag: 'A-1042' }

    // Default ranking surfaces `note` first; a domain list wins instead.
    expect(summarizePayload(payload, 'created')).toBe('note: relabelled · assetTag: A-1042')
    expect(
      summarizePayload(payload, 'created', { max: 1, priority: ['assetTag', 'note'] }),
    ).toBe('assetTag: A-1042 · +1 more')
  })
})

describe('subject rendering', () => {
  it('recognises the describer reference shape, structurally', () => {
    expect(isSubjectRef({ id: '1', type: 'Widget', parts: {} })).toBe(true)
    expect(isSubjectRef({ id: '1', type: 'Widget' })).toBe(false)
    expect(isSubjectRef({ id: '1', type: 'Widget', parts: {}, extra: 1 })).toBe(false)
    expect(isSubjectRef({ id: '1', type: 'Widget', parts: [] })).toBe(false)
    expect(isSubjectRef(['1', 'Widget', {}])).toBe(false)
  })

  it('renders embedded references with the app wording', () => {
    const ref = { id: '9', type: 'Permission', parts: { system: 'Vault', name: 'member' } }
    expect(formatValue(ref, { subject: renderSubject })).toBe('Vault / member')
  })

  it('degrades unknown types through the fallback instead of breaking', () => {
    const ref = { id: '9', type: 'Vault', parts: { name: 'Backups', shared: true } }
    expect(formatValue(ref, { subject: renderSubject })).toBe('Vault: Backups')
    expect(defaultSubjectFallback('Vault', {})).toBe('Vault')
  })

  it('lets formatters recurse into nested parts', () => {
    expect(
      renderSubject('GrantRequest', {
        permission: { system: 'Directory', name: 'member' },
        resource: 'core',
      }),
    ).toBe('Directory / member [core]')
  })

  it('tolerates missing parts via str defaults', () => {
    expect(renderSubject('Permission', {})).toBe('? / ?')
    expect(str({ a: 1 }, 'a', 'x')).toBe('x')
  })

  it('renders a deletion payload as the single subject row', () => {
    const rows = payloadRows(
      { id: '9', type: 'Permission', parts: { system: 'Vault', name: 'member' } },
      'deleted',
      { subject: renderSubject },
    )
    expect(rows).toEqual([{ field: 'subject', from: null, to: 'Vault / member' }])
  })

  it('threads the renderer through transition pairs', () => {
    const rows = payloadRows(
      {
        level: [
          { id: '1', type: 'Permission', parts: { system: 'Billing', name: 'Sales' } },
          { id: '2', type: 'Permission', parts: { system: 'Billing', name: 'Reporting' } },
        ],
      },
      'updated',
      { subject: renderSubject },
    )
    expect(rows).toEqual([{ field: 'level', from: 'Billing / Sales', to: 'Billing / Reporting' }])
  })
})

describe('a replaced describer', () => {
  // An application whose describer emits something other than the
  // shipped {id, type, parts}: the bundle carries it untouched, so
  // the view has to be told how to read it.
  const readSubjectRef: ReadSubjectRef = (value) => {
    if (typeof value !== 'object' || value === null || Array.isArray(value)) {
      return null
    }
    const candidate = value as Record<string, unknown>
    return typeof candidate.__subject === 'string'
      ? { type: candidate.__subject, parts: (candidate.attrs ?? {}) as Record<string, unknown> }
      : null
  }
  const subject = createSubjectRenderer({
    Person: (parts) => `${str(parts, 'first', '?')} ${str(parts, 'last', '?')}`,
  })
  const ada = { __subject: 'Person', attrs: { first: 'Ada', last: 'Lovelace' } }

  it('renders an embedded reference the reader recognises', () => {
    const rows = payloadRows({ owner: [null, ada] }, 'reassigned', { subject, readSubjectRef })
    expect(rows).toEqual([{ field: 'owner', from: '—', to: 'Ada Lovelace' }])
  })

  it('lets the reader decide what a deletion payload is', () => {
    const rows = payloadRows(ada, 'deleted', { subject, readSubjectRef })
    expect(rows).toEqual([{ field: 'subject', from: null, to: 'Ada Lovelace' }])
  })

  it('is inert without the reader - the shape is not guessed at', () => {
    expect(formatValue(ada, { subject })).toBe(JSON.stringify(ada))
  })

  it('leaves the default reader strict about the shipped shape', () => {
    const withExtra = { id: '1', type: 'Person', parts: { first: 'Ada' }, url: '/people/1' }
    expect(formatValue(withExtra, { subject })).toBe(JSON.stringify(withExtra))
  })
})

describe('createAuditView', () => {
  const view = createAuditView({
    subject: createSubjectRenderer({ Person: (parts) => str(parts, 'first', '?') }),
    priority: ['state'],
    max: 1,
  })

  it('binds the configuration once for every helper', () => {
    expect(view.rows({ state: ['draft', 'live'] }, 'published')).toEqual([
      { field: 'state', from: 'draft', to: 'live' },
    ])
    expect(view.summary({ state: ['draft', 'live'], note: 'x' }, 'published')).toContain(
      'state: draft → live',
    )
    expect(view.value({ id: '1', type: 'Person', parts: { first: 'Ada' } })).toBe('Ada')
    expect(view.subject('Person', { first: 'Ada' })).toBe('Ada')
  })

  it('lets one call override part of what was bound', () => {
    const payload = { state: ['draft', 'live'], note: 'why', name: ['a', 'b'] }
    // Bound max is 1, so the default summary stops after one field.
    expect(view.summary(payload, 'published')).toContain('+2 more')
    // The same view, asked for room this once.
    expect(view.summary(payload, 'published', { max: 3 })).not.toContain('more')
  })
})
