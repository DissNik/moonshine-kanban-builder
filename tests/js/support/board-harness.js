import { readFileSync } from 'node:fs'
import vm from 'node:vm'
import * as order from '../../../resources/js/column-order.js'
import * as scroll from '../../../resources/js/board-scroll.js'
import * as drag from '../../../resources/js/column-drag.js'

// Execute the complete production factory. Only browser/Sortable/HTTP boundaries are supplied by the harness.
export function boardHarness(t, config = {}) {
    class Element extends EventTarget {
        constructor(dataset = {}) {
            super()
            this.dataset = dataset
            this.children = []
            this.attributes = []
            this.classes = new Set()
            this.classList = {
                add: (...names) => names.forEach((name) => this.classes.add(name)),
                remove: (...names) => names.forEach((name) => this.classes.delete(name)),
            }
            this.scrollLeft = this.scrollTop = 0
            this.clientWidth = 300
            this.scrollWidth = 900
        }
        setAttribute(name, value) {
            this.removeAttribute(name)
            this.attributes.push({ name, value })
        }
        removeAttribute(name) {
            this.attributes = this.attributes.filter((attribute) => attribute.name !== name)
        }
        getAttribute(name) {
            return this.attributes.find((attribute) => attribute.name === name)?.value ?? null
        }
        querySelectorAll(selector) {
            return selector.startsWith(':scope')
                ? this.children.filter((child) => child.dataset.columnLocked === '0')
                : []
        }
        querySelector() {
            return null
        }
        closest(selector) {
            return selector === '.kanban-column-scroll' ? (this.nestedScroll ?? null) : null
        }
        contains(child) {
            return this.children.includes(child)
        }
        getBoundingClientRect() {
            return { left: 0, right: 300 }
        }
    }
    const created = [],
        timers = new Map(),
        window = new EventTarget(),
        document = new Element()
    let nextTimer = 0
    window.location = { origin: 'https://fixture.test', search: '' }
    window.setTimeout = (fn) => {
        timers.set(++nextTimer, fn)
        return nextTimer
    }
    window.clearTimeout = (id) => timers.delete(id)
    window.setInterval = window.setTimeout
    window.clearInterval = window.clearTimeout
    window.requestAnimationFrame = (callback) => callback()
    class Sortable {
        handleEvent() {}
        _onDragOver() {}
        static create(element, options) {
            const instance = {
                el: element,
                options,
                destroyed: false,
                destroy() {
                    this.destroyed = true
                },
            }
            created.push(instance)
            return instance
        }
        static get() {
            return null
        }
    }
    const requests = [],
        errors = []
    const axios = {
        get: async (...args) => {
            requests.push(['GET', ...args])
            return { data: { changed: false } }
        },
        post: async (...args) => {
            requests.push(['POST', ...args])
            return { data: { version: 8 } }
        },
    }
    const source = readFileSync(new URL('../../../resources/js/script.js', import.meta.url), 'utf8')
        .replace(/^import '[^']+'\n/gm, '')
        .replace(/^import[\s\S]*?from '[^']+'\n/gm, '')
    const context = {
        window,
        document,
        Sortable,
        Element,
        HTMLElement: Element,
        axios,
        URL,
        URLSearchParams,
        Date,
        CustomEvent: class extends Event {
            constructor(type, options) {
                super(type)
                this.detail = options.detail
            }
        },
        console: { error: (...args) => errors.push(args) },
        ...order,
        ...scroll,
        ...drag,
    }
    vm.runInNewContext(source, context, { filename: 'kanban-production.js' })
    const root = new Element(),
        strip = new Element()
    const board = window.kanbanBoard({
        initialSnapshot: {
            columns: [
                { id: 'a', items: [] },
                { id: 'basket', locked: true, items: [] },
                { id: 'b', items: [] },
            ],
        },
        columnReorderUrl: '/columns',
        snapshotUrl: '/snapshot',
        refreshEvents: ['fixture:refresh'],
        columnReorderRequest: { orderedColumnIds: 'ordered_column_ids', version: 'version' },
        ...config,
    })
    const mount = (instance) => {
        instance.$el = root
        instance.$refs = { columns: strip }
        instance.$nextTick = (callback) => callback()
        instance.init()
        t.after(() => instance.destroy())
        return instance
    }
    mount(board)
    return {
        board,
        replace: () => mount(window.kanbanBoard(config)),
        root,
        strip,
        window,
        document,
        Element,
        requests,
        axios,
        errors,
        created,
        timers,
        async flushTimers() {
            const pending = [...timers]
            timers.clear()
            for (const [, callback] of pending) await callback()
            await new Promise(setImmediate)
        },
    }
}
