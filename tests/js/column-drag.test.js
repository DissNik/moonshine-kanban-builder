import assert from 'node:assert/strict'
import test from 'node:test'

import { sortablePositionChanged } from '../../resources/js/column-drag.js'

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
