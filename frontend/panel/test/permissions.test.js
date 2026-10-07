import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  assignableRoles,
  canChangeRole,
  canCreateMembers,
  canManageSites,
  canRemove,
  canRename,
  canSetPassword,
} from '../src/permissions.js'

const member = (id, role, workspace_id = 1) => ({ id, role, workspace_id })
const owner = member(1, 'owner')
const admin = member(2, 'admin')
const peerAdmin = member(3, 'admin')
const operator = member(4, 'operator')
const peerOperator = member(5, 'operator')
const stranger = member(6, 'operator', 2)

test('who may create which roles (owner is never assignable)', () => {
  assert.deepEqual(assignableRoles(owner), ['admin', 'operator'])
  assert.deepEqual(assignableRoles(admin), ['operator'])
  assert.deepEqual(assignableRoles(operator), [])
  assert.equal(canCreateMembers(owner), true)
  assert.equal(canCreateMembers(admin), true)
  assert.equal(canCreateMembers(operator), false)
})

// actor, target, rename, changeRole, setPassword, remove  - the same matrix as WorkspaceMemberPolicyTest
const matrix = [
  ['owner -> admin', owner, admin, true, true, true, true],
  ['owner -> operator', owner, operator, true, true, true, true],
  ['admin -> operator', admin, operator, true, false, true, true],
  ['admin -> peer admin', admin, peerAdmin, false, false, false, false],
  ['admin -> owner', admin, owner, false, false, false, false],
  ['operator -> admin', operator, admin, false, false, false, false],
  ['operator -> owner', operator, owner, false, false, false, false],
  ['operator -> peer operator', operator, peerOperator, false, false, false, false],
]

for (const [name, actor, target, rename, role, password, remove] of matrix) {
  test(`colleague: ${name}`, () => {
    assert.equal(canRename(actor, target), rename, 'rename')
    assert.equal(canChangeRole(actor, target), role, 'changeRole')
    assert.equal(canSetPassword(actor, target), password, 'setPassword')
    assert.equal(canRemove(actor, target), remove, 'remove')
  })
}

for (const actor of [owner, admin, operator]) {
  test(`${actor.role} may only rename themselves`, () => {
    assert.equal(canRename(actor, actor), true)
    assert.equal(canChangeRole(actor, actor), false)
    assert.equal(canSetPassword(actor, actor), false)
    assert.equal(canRemove(actor, actor), false)
  })

  test(`${actor.role} can do nothing to another workspace's member`, () => {
    assert.equal(canRename(actor, stranger), false)
    assert.equal(canChangeRole(actor, stranger), false)
    assert.equal(canSetPassword(actor, stranger), false)
    assert.equal(canRemove(actor, stranger), false)
  })
}

test('only owners and admins manage sites', () => {
  assert.equal(canManageSites(owner), true)
  assert.equal(canManageSites(admin), true)
  assert.equal(canManageSites(operator), false)
})
