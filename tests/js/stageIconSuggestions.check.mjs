// node tests/js/stageIconSuggestions.check.mjs
import assert from 'node:assert/strict'
import { suggestStageIcons } from '../../resources/js/utils/stageIconSuggestions.ts'

assert.equal(suggestStageIcons('عقد')[0], 'tabler-signature')
assert.equal(suggestStageIcons('المُعاينة')[0], 'tabler-helmet')
assert.equal(suggestStageIcons('عرض سعر 3D')[0], 'tabler-file-invoice')
assert.ok(suggestStageIcons('عرض سعر 3D').includes('tabler-cube'))
assert.equal(suggestStageIcons('الرقص')[0], 'tabler-flag')
assert.equal(suggestStageIcons('عملاء')[0], 'tabler-users')
assert.equal(suggestStageIcons('تصوير')[0], 'tabler-camera')
assert.deepEqual(suggestStageIcons(''), [])
console.log('ok')
