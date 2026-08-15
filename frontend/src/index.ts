/**
 * Presentation helpers for locksyk/audit-trail-bundle payloads.
 *
 * The bundle's AuditTrailRecorder writes these payload shapes, keyed
 * by the entry's action: "created" carries plain snapshot values,
 * "deleted" carries whatever the application's describer returned for
 * the subject, and every other action carries `[old, new]` pairs for
 * each changed field. The action therefore decides how a value is
 * read: a plain two-element array in a created payload is data, not a
 * transition. Owning-side many-to-many changes carry a
 * `{added: [...], removed: [...]}` object per collection field
 * (creation snapshots carry the initial contents as a plain list).
 * Those shapes are the recorder's own, so they are assumed here.
 *
 * A subject reference is not the recorder's: the bundle carries
 * whatever its configured describer returned, without reading a key
 * of it. So recognizing one is configurable - pass `readSubjectRef`
 * to say what your describer emits. The default reads what the
 * shipped SubjectPartsDescriber writes, which is what an application
 * that has not replaced its describer will have.
 *
 * An event's identity is the (subjectType, action) column pair - there
 * is no composed verb string to take apart. Subjects appear everywhere
 * as data, never as sentences: the wording lives HERE, in an
 * app-supplied formatter registry (createSubjectRenderer), so the
 * record stays data and the wording stays current.
 */

/** Leaf values identifying a subject; values may nest further maps. */
export type SubjectParts = Record<string, unknown>

/** The shipped describer's reference shape for a subject as data. */
export interface SubjectRef {
  id: string
  type: string
  parts: SubjectParts
}

export function isSubjectRef(value: unknown): value is SubjectRef {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    return false
  }
  const candidate = value as Record<string, unknown>
  return (
    Object.keys(candidate).length === 3 &&
    typeof candidate.id === 'string' &&
    typeof candidate.type === 'string' &&
    typeof candidate.parts === 'object' &&
    candidate.parts !== null &&
    !Array.isArray(candidate.parts)
  )
}

/**
 * What rendering a subject actually needs: its type, to pick a
 * formatter, and its parts, to word it. No id - nothing here reads
 * one, so nothing here should demand one.
 */
export interface SubjectFacts {
  type: string
  parts: SubjectParts
}

/**
 * Recognizes a subject inside a payload and yields what rendering
 * needs, or null when the value is not a subject.
 *
 * This is the seam for a replaced describer. The PHP interface asks
 * only for a payload fragment, so an application that emits a
 * different reference shape says here how to read it, and everything
 * else - rows, summaries, embedded values - follows.
 */
export type ReadSubjectRef = (value: unknown) => SubjectFacts | null

/** Reads what the shipped SubjectPartsDescriber writes. */
export const defaultSubjectRefReader: ReadSubjectRef = (value) =>
  isSubjectRef(value) ? { type: value.type, parts: value.parts } : null

/** Renders one subject: per-type wording over its parts. */
export type RenderSubject = (type: string, parts: SubjectParts) => string

/**
 * One type's wording. The second argument renders another type, for
 * subjects whose parts embed another subject's parts.
 */
export type SubjectFormatter = (parts: SubjectParts, render: RenderSubject) => string

/**
 * A string part, tolerating absence: renderers must survive parts
 * written before a key existed (or after it stopped existing) - the
 * default is the forward-compatibility mechanism, not decoration.
 */
export function str(parts: SubjectParts, key: string, defaultValue = ''): string {
  const value = parts[key]
  return typeof value === 'string' ? value : defaultValue
}

/** A nested parts map, tolerating absence the way `str` does. */
export function nestedParts(parts: SubjectParts, key: string): SubjectParts {
  const value = parts[key]
  return typeof value === 'object' && value !== null && !Array.isArray(value)
    ? (value as SubjectParts)
    : {}
}

/**
 * The fallback for types with no formatter: the type plus whatever
 * parts join legibly. Never throws - an unknown type must degrade,
 * not break the timeline.
 */
export function defaultSubjectFallback(type: string, parts: SubjectParts): string {
  const leaves = Object.values(parts).filter(
    (value): value is string | number => typeof value === 'string' || typeof value === 'number',
  )
  return leaves.length === 0 ? type : `${type}: ${leaves.join(', ')}`
}

/**
 * Builds the app's subject renderer from a registry keyed by subject
 * type - the wording module. Formatters can recurse via their second
 * argument (a line item rendering its order, say).
 */
export function createSubjectRenderer(
  formatters: Record<string, SubjectFormatter>,
  fallback: (type: string, parts: SubjectParts) => string = defaultSubjectFallback,
): RenderSubject {
  const render: RenderSubject = (type, parts) => {
    const formatter = formatters[type]
    return formatter ? formatter(parts, render) : fallback(type, parts)
  }
  return render
}

export interface FormatOptions {
  /**
   * The app's subject renderer; embedded subject references render
   * through it. Without one, references degrade through
   * defaultSubjectFallback.
   */
  subject?: RenderSubject
  /**
   * How to tell a subject from any other payload value. Defaults to
   * the shipped describer's shape; replace it when yours differs.
   */
  readSubjectRef?: ReadSubjectRef
}

export interface PayloadRow {
  field: string
  /** null = not a transition (creation snapshot / deletion). */
  from: string | null
  to: string
}

const ISO_DATETIME = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/

export function formatValue(value: unknown, options: FormatOptions = {}): string {
  if (value === null || value === undefined) {
    return '—'
  }
  // Asked before the built-in handling, so a describer that encodes a
  // subject as something other than a map - a tagged string, say -
  // still renders as a subject rather than as its raw self.
  const subject = (options.readSubjectRef ?? defaultSubjectRefReader)(value)
  if (subject !== null) {
    return (options.subject ?? defaultSubjectFallback)(subject.type, subject.parts)
  }
  if (typeof value === 'boolean') {
    return value ? 'yes' : 'no'
  }
  if (typeof value === 'string') {
    return ISO_DATETIME.test(value) ? new Date(value).toLocaleString() : value
  }
  if (Array.isArray(value)) {
    return value.length === 0 ? '—' : value.map((entry) => formatValue(entry, options)).join(', ')
  }
  if (typeof value === 'object') {
    return JSON.stringify(value)
  }
  return String(value)
}

function isTransitionPayload(action: string): boolean {
  return action !== 'created' && action !== 'deleted'
}

/** The recorder's shape for an owning-side many-to-many change. */
export interface CollectionChange {
  added: unknown[]
  removed: unknown[]
}

export function isCollectionChange(value: unknown): value is CollectionChange {
  return (
    typeof value === 'object' &&
    value !== null &&
    !Array.isArray(value) &&
    Object.keys(value).length === 2 &&
    Array.isArray((value as Record<string, unknown>).added) &&
    Array.isArray((value as Record<string, unknown>).removed)
  )
}

export function payloadRows(
  payload: Record<string, unknown>,
  action: string,
  options: FormatOptions = {},
): PayloadRow[] {
  // A deletion payload IS the subject's reference: one row, because
  // after the row is gone the reference is all a reader has.
  if ((options.readSubjectRef ?? defaultSubjectRefReader)(payload) !== null) {
    return [{ field: 'subject', from: null, to: formatValue(payload, options) }]
  }
  const paired = isTransitionPayload(action)
  return Object.entries(payload).flatMap(([field, value]): PayloadRow[] => {
    if (isCollectionChange(value)) {
      // One row per direction so additions and removals read separately.
      const rows: PayloadRow[] = []
      if (value.added.length > 0) {
        rows.push({
          field,
          from: null,
          to: value.added.map((v) => `+${formatValue(v, options)}`).join(', '),
        })
      }
      if (value.removed.length > 0) {
        rows.push({
          field,
          from: null,
          to: value.removed.map((v) => `-${formatValue(v, options)}`).join(', '),
        })
      }
      return rows.length > 0 ? rows : [{ field, from: null, to: '—' }]
    }
    if (paired && Array.isArray(value) && value.length === 2) {
      return [{ field, from: formatValue(value[0], options), to: formatValue(value[1], options) }]
    }
    return [{ field, from: null, to: formatValue(value, options) }]
  })
}

/**
 * Fields worth surfacing in the one-line summary, in order. Generic on
 * purpose; pass `options.priority` to rank your own domain's fields.
 */
export const DEFAULT_SUMMARY_PRIORITY: readonly string[] = [
  'note',
  'title',
  'name',
  'label',
  'state',
  'status',
  'email',
  'displayName',
  'active',
]

export interface SummarizeOptions extends FormatOptions {
  /** How many fields to spell out before "+N more" (default 2). */
  max?: number
  /** Field ranking to use instead of DEFAULT_SUMMARY_PRIORITY. */
  priority?: readonly string[]
}

/**
 * The one or two most telling values, compactly - the rest is behind
 * the row's expand toggle.
 */
export function summarizePayload(
  payload: Record<string, unknown>,
  action: string,
  options: SummarizeOptions = {},
): string {
  const max = options.max ?? 2
  const priority = options.priority ?? DEFAULT_SUMMARY_PRIORITY

  const split = payloadRows(payload, action, options)
  if (split.length === 0) {
    return ''
  }

  // A collection change yields one row per direction; the summary reads
  // better with both on a single "field: +A, -B" part.
  const rows: PayloadRow[] = []
  for (const row of split) {
    const prev = rows.find((r) => r.field === row.field && r.from === null && row.from === null)
    if (prev) {
      prev.to = `${prev.to}, ${row.to}`
    } else {
      rows.push({ ...row })
    }
  }

  const byPriority = [...rows].sort((a, b) => {
    const ia = priority.indexOf(a.field)
    const ib = priority.indexOf(b.field)
    return (ia === -1 ? priority.length : ia) - (ib === -1 ? priority.length : ib)
  })

  const parts = byPriority
    .slice(0, max)
    .map((row) =>
      row.from === null ? `${row.field}: ${row.to}` : `${row.field}: ${row.from} → ${row.to}`,
    )
  const remaining = rows.length - max
  if (remaining > 0) {
    parts.push(`+${remaining} more`)
  }

  return parts.join(' · ')
}

/**
 * An application's view configuration, bound once.
 *
 * The free functions above take their configuration per call, which
 * is fine for one call site and tedious for a component tree. This is
 * the same configuration as an object, so wording, reference reading
 * and summary ranking are decided in one place - the counterpart of
 * configuring the bundle once in `config/packages/audit_trail.yaml`.
 */
export interface AuditView {
  /** Detail rows for one entry's payload. */
  rows(payload: Record<string, unknown>, action: string, overrides?: FormatOptions): PayloadRow[]
  /** The one-line summary for a list view. */
  summary(
    payload: Record<string, unknown>,
    action: string,
    overrides?: SummarizeOptions,
  ): string
  /** A single payload value, for a column of your own. */
  value(value: unknown, overrides?: FormatOptions): string
  /** The subject column: per-type wording over the entry's parts. */
  subject(type: string, parts: SubjectParts): string
}

/**
 * Binds a configuration once. Each call may still override part of it -
 * a summary that wants room for one more field, a column that words
 * subjects differently - because binding everything for good would
 * just move the threading problem rather than solve it. Overrides
 * merge over the bound configuration, key by key.
 */
export function createAuditView(config: SummarizeOptions = {}): AuditView {
  return {
    rows: (payload, action, overrides) =>
      payloadRows(payload, action, { ...config, ...overrides }),
    summary: (payload, action, overrides) =>
      summarizePayload(payload, action, { ...config, ...overrides }),
    value: (value, overrides) => formatValue(value, { ...config, ...overrides }),
    subject: (type, parts) => (config.subject ?? defaultSubjectFallback)(type, parts),
  }
}
