import assert from 'node:assert/strict'
import test from 'node:test'
import { boardHarness } from './support/board-harness.js'

const ids = (board) => Array.from(board.columns, (column) => column.id)

test('repeated mount keeps one wheel/window listener and disposal removes both', async (t) => {
    const h = boardHarness(t)
    assert.deepEqual(ids(h.board), ['a', 'b', 'basket'])
    const first = h.created.at(-1)
    h.board.init()
    assert.equal(first.destroyed, true)
    const scroll = new h.Element()
    h.board.initBoardScroll(scroll)
    h.board.initBoardScroll(scroll)
    const wheel = () => Object.assign(new Event('wheel', { cancelable: true }), { deltaX: 0, deltaY: 120 })
    const event = wheel()
    scroll.dispatchEvent(event)
    assert.equal(scroll.scrollLeft, 120)
    assert.equal(event.defaultPrevented, true)
    const nested = new h.Element()
    nested.scrollTop = 20
    nested.clientHeight = 300
    nested.scrollHeight = 900
    nested.nestedScroll = nested
    scroll.children.push(nested)
    const nestedEvent = wheel()
    nested.dispatchEvent(nestedEvent)
    // The browser bubbles wheel from the nested target to the registered container listener.
    Object.defineProperty(nestedEvent, 'target', { value: nested })
    h.board.boardScrollWheelHandler(nestedEvent)
    assert.equal(scroll.scrollLeft, 120)
    assert.equal(nestedEvent.defaultPrevented, false)
    h.board.destroy()
    h.board.destroy()
    scroll.dispatchEvent(wheel())
    h.window.dispatchEvent(new Event('fixture:refresh'))
    await new Promise(setImmediate)
    assert.equal(scroll.scrollLeft, 120)
    assert.equal(h.requests.length, 0)
    assert.equal(h.timers.size, 0)
    assert.ok(h.created.every((instance) => instance.destroyed))
})

test('column drag callbacks set and clear drag state and reject nested destinations', (t) => {
    const h = boardHarness(t),
        sortable = h.created.at(-1),
        item = new h.Element(),
        clone = new h.Element()
    item.parentElement = h.strip
    assert.equal(sortable.options.forceFallback, true)
    assert.equal(sortable.options.direction, 'horizontal')
    assert.equal(sortable.options.handle, '.kanban-column-header')
    assert.equal(sortable.options.preventOnFilter, false)
    for (const action of ['button', 'a', '.kanban-column-actions'])
        assert.ok(sortable.options.filter.split(', ').includes(action))
    assert.equal(sortable.options.onMove({ dragged: item, from: h.strip, to: h.strip }), true)
    assert.equal(sortable.options.onMove({ dragged: item, from: h.strip, to: item }), false)
    sortable.options.onChoose({ item })
    assert.equal(item.getAttribute('x-ignore'), '')
    sortable.options.onStart({ item, clone })
    assert.equal(h.board.columnDragging, true)
    assert.equal(item.classes.has('kanban-column-lift'), true)
    assert.equal(clone.classes.has('kanban-column-fallback'), true)
    sortable.options.onEnd({ item, from: h.strip, to: h.strip, oldDraggableIndex: 1, newDraggableIndex: 1 })
    assert.equal(item.getAttribute('x-ignore'), null)
    assert.equal(item.classes.has('kanban-column-lift'), false)
    assert.equal(h.board.columnDragging, false)
    assert.equal(h.requests.length, 0)
})

test('a snapshot response received during a newly started column drag cannot replace the board', async (t) => {
    const h = boardHarness(t)
    let resolve
    h.axios.get = () =>
        new Promise((done) => {
            resolve = done
        })
    const refresh = h.board.refresh()
    h.created.at(-1).options.onStart({ item: new h.Element(), clone: new h.Element() })
    resolve({ data: { changed: true, columns: [{ id: 'replacement', items: [] }], version: 4 } })
    assert.equal(await refresh, false)
    assert.deepEqual(ids(h.board), ['a', 'b', 'basket'])
    assert.equal(h.board.pendingRefresh, true)
})

test('successful column persistence sends movable ids and updates the version; failure restores columns and refreshes', async (t) => {
    const h = boardHarness(t)
    h.board.snapshotMeta = { column_order_version: 7 }
    h.strip.children = ['b', 'a', 'basket'].map(
        (id) => new h.Element({ kanbanColumnId: id, columnLocked: id === 'basket' ? '1' : '0' }),
    )
    await h.board.persistColumnOrder()
    assert.deepEqual(ids(h.board), ['b', 'a', 'basket'])
    assert.deepEqual(JSON.parse(JSON.stringify(h.requests[0][2])), { ordered_column_ids: ['b', 'a'], version: 7 })
    assert.equal(h.board.snapshotMeta.column_order_version, 8)
    h.strip.children.reverse()
    h.axios.post = async () => {
        throw new Error('conflict')
    }
    await h.board.persistColumnOrder()
    assert.deepEqual(ids(h.board), ['b', 'a', 'basket'])
    assert.equal(h.board.columnReorderInFlight, false)
    assert.equal(h.timers.size, 1)
    await h.flushTimers()
    assert.equal(h.requests.at(-1)[0], 'GET')
})

test('a replacement controller on the same host disposes the previous controller', (t) => {
    const h = boardHarness(t),
        scroll = new h.Element()
    h.board.initBoardScroll(scroll)
    const previousSortable = h.created.at(-1)
    const replacement = h.replace()
    assert.equal(h.board.initialized, false)
    assert.equal(previousSortable.destroyed, true)
    assert.equal(h.root.__kanbanBoardInstance, replacement)
    const event = Object.assign(new Event('wheel', { cancelable: true }), { deltaX: 0, deltaY: 120 })
    scroll.dispatchEvent(event)
    assert.equal(scroll.scrollLeft, 0)
})

test('reinitializing polling retains one timer and disposal clears it', (t) => {
    const h = boardHarness(t, { transport: { mode: 'polling', allowedModes: ['polling'], polling: { interval: 500 } } })
    assert.equal(h.timers.size, 1)
    h.board.init()
    assert.equal(h.timers.size, 1)
    h.board.destroy()
    assert.equal(h.timers.size, 0)
})
