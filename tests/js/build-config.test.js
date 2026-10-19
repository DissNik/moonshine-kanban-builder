import assert from 'node:assert/strict'
import test from 'node:test'
import config from '../../vite.config.js'

test('resolved build config avoids copying public output back into itself', () => {
    assert.equal(config.publicDir, false)
    assert.equal(config.build.emptyOutDir, true)
    assert.equal(config.build.outDir, 'public')
    assert.equal(config.build.rollupOptions.input, 'resources/js/script.js')
})
