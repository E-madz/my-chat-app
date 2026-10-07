// Mirrors backend/app/Policies/*. This only decides which buttons to SHOW; the server enforces every
// rule and answers 403/404 regardless. If the two ever disagree, the server wins and the UI shows its message.

const RANK = { owner: 3, admin: 2, operator: 1 }

const outranks = (a, b) => (RANK[a] ?? 0) > (RANK[b] ?? 0)
const sameWorkspace = (actor, target) => actor.workspace_id === target.workspace_id
const isSelf = (actor, target) => actor.id === target.id

/** Roles the actor may give to a new member. `owner` is never assignable. */
export function assignableRoles(actor) {
  return ['admin', 'operator'].filter((role) => outranks(actor.role, role))
}

export const canCreateMembers = (actor) => assignableRoles(actor).length > 0

export const canRename = (actor, target) =>
  sameWorkspace(actor, target) && (isSelf(actor, target) || outranks(actor.role, target.role))

export const canChangeRole = (actor, target) =>
  sameWorkspace(actor, target) && actor.role === 'owner' && !isSelf(actor, target) && target.role !== 'owner'

export const canSetPassword = (actor, target) =>
  sameWorkspace(actor, target) && !isSelf(actor, target) && outranks(actor.role, target.role)

export const canRemove = canSetPassword

export const canManageSites = (actor) => outranks(actor.role, 'operator')
