import assert from 'node:assert/strict'
import test from 'node:test'

import { isTopLevelColumnMove, sortablePositionChanged } from '../../resources/js/column-drag.js'

test('accepts a column move only inside the top-level columns strip', () => {
    const root = {}
    const dragged = { parentElement: root }

    assert.equal(isTopLevelColumnMove({ root, dragged, from: root, to: root }), true)
})

test('rejects nested column and card-list destinations', () => {
    const root = {}
    const dragged = { parentElement: root }
    const nestedColumn = { parentElement: root }
    const cardList = { parentElement: nestedColumn }

    assert.equal(isTopLevelColumnMove({ root, dragged, from: root, to: nestedColumn }), false)
    assert.equal(isTopLevelColumnMove({ root, dragged, from: root, to: cardList }), false)
    assert.equal(isTopLevelColumnMove({ root, dragged, from: cardList, to: root }), false)
})

test('detects only real sortable position changes', () => {
    const root = {}

    assert.equal(
        sortablePositionChanged({
            from: root,
            to: root,
            oldDraggableIndex: 1,
            newDraggableIndex: 1,
        }),
        false,
    )
    assert.equal(
        sortablePositionChanged({
            from: root,
            to: root,
            oldDraggableIndex: 1,
            newDraggableIndex: 2,
        }),
        true,
    )
})
