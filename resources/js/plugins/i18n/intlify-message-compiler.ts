/**
 * main.js must import this file before `./plugins/vuetify` (and any other vue-i18n user).
 *
 * Do NOT use compileToFunction() for string messages: it uses `new Function()` internally
 * (see @intlify/core-base compileToFunction) and breaks strict CSP (no 'unsafe-eval').
 * Use compile() only: with __INTLIFY_JIT_COMPILATION__ + jit, strings compile to AST → format(ast)
 * (closure interpreter, CSP-safe).
 */
import 'vue-i18n'
import { compile, isMessageAST, registerMessageCompiler } from '@intlify/core-base'

registerMessageCompiler((message: unknown, context: any) => {
  if (typeof message === 'string')
    return compile(message, context)
  if (isMessageAST(message))
    return compile(message as any, context)
  return compile(message as any, context)
})
