// node --experimental-transform-types tests/js/geolocation.check.mjs
import assert from 'node:assert/strict'
import { mock } from 'node:test'
import { getAccuratePosition } from '../../resources/js/utils/geolocation.ts'

mock.timers.enable({ apis: ['setTimeout'] })

let watches
Object.defineProperty(globalThis, 'navigator', {
  configurable: true,
  value: {
    geolocation: {
      watchPosition: (ok, fail, opts) => watches.push({ ok, fail, opts, active: true }),
      clearWatch: (id) => { watches[id - 1].active = false },
    },
  },
})

const error = code => ({ code, PERMISSION_DENIED: 1, POSITION_UNAVAILABLE: 2, TIMEOUT: 3 })
const reading = accuracy => ({ coords: { latitude: 30, longitude: 31, accuracy } })
const start = () => {
  watches = []
  return getAccuratePosition().then(loc => ({ loc }), err => ({ reason: err.reason }))
}
const allStopped = () => assert.ok(watches.every(w => !w.active))

// خطأ مؤقت ثم قراءة من موقع الشبكة = نجاح
let result = start()
watches[0].fail(error(2))
mock.timers.tick(1_000)
assert.equal(watches[1].opts.enableHighAccuracy, false)
watches[1].ok(reading(800))
mock.timers.tick(11_000)
assert.equal((await result).loc.accuracy, 800)
allStopped()

// المراقبة الدقيقة تتعافى بعد الخطأ
result = start()
watches[0].fail(error(2))
watches[0].ok(reading(10))
assert.equal((await result).loc.accuracy, 10)
allStopped()

// مهلة بعد قراءة تقريبية لا تقطع انتظار القراءة الأدق
result = start()
watches[0].ok(reading(800))
watches[0].fail(error(3))
watches[0].ok(reading(10))
assert.equal((await result).loc.accuracy, 10)
allStopped()

// رفض الإذن يفشل فوراً
result = start()
watches[0].fail(error(1))
assert.equal((await result).reason, 'denied')
allStopped()

// خطأ مستمر يفشل بسببه الحقيقي عند انتهاء المهلة
result = start()
watches[0].fail(error(2))
mock.timers.tick(1_000)
watches[1].fail(error(2))
mock.timers.tick(11_000)
assert.equal((await result).reason, 'unavailable')
allStopped()

console.log('ok')
