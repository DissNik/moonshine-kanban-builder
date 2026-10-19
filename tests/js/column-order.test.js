import assert from 'node:assert/strict'
import test from 'node:test'

import {
    columnOrderRequestPayload,
    lockedColumnsLast,
    movableColumnIds,
    reorderMovableColumns,
    withColumnOrderVersion,
} from '../../resources/js/column-order.js'

const columns = () => [
    { id: 'a', locked: false },
    { id: 'b', locked: false },
    { id: 'basket', locked: true },
]

test('normalizes locked columns after movable columns on init and refresh', () => {
    assert.deepEqual(
        lockedColumnsLast([
            { id: 'a', locked: false },
            { id: 'basket', locked: true },
            { id: 'b', locked: false },
        ]),
        columns(),
    )
})

test('rejects incomplete or duplicate orders without mutating source', () => {
    const source = columns()

    assert.throws(() => reorderMovableColumns(source, ['a']), /Invalid movable column order/)
    assert.throws(() => reorderMovableColumns(source, ['a', 'a']), /Invalid movable column order/)
    assert.deepEqual(source, columns())
})

test('stores the successful optimistic lock version in snapshot meta', () => {
    assert.deepEqual(withColumnOrderVersion({ timestamp: 'now', column_order_version: 7 }, { version: 8 }), {
        timestamp: 'now',
        column_order_version: 8,
    })
    assert.deepEqual(withColumnOrderVersion({ timestamp: 'now' }, {}), { timestamp: 'now' })
})
