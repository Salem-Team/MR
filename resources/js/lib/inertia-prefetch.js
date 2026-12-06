/**
 * Re-export Inertia Vue3. Default prefetch=false to avoid loading extra page JS/CSS
 * during audits and on marketing pages; set prefetch on specific <Link> where needed.
 */
// Deep path forces ESM entry; package exports may resolve to a different chunk in audits.
// eslint-disable-next-line antfu/no-import-node-modules-by-path -- intentional ESM entry for Link patch
import * as Inertia from '../../../node_modules/@inertiajs/vue3/dist/index.esm.js'

const OriginalLink = Inertia.Link
const Link
  = OriginalLink && OriginalLink.props
    ? {
        ...OriginalLink,
        props: {
          ...OriginalLink.props,
          prefetch: { type: [Boolean, String, Array], default: false },
        },
      }
    : OriginalLink

export const App = Inertia.App
export const Deferred = Inertia.Deferred
export const Form = Inertia.Form
export const Head = Inertia.Head
export const InfiniteScroll = Inertia.InfiniteScroll
export { Link }
export const WhenVisible = Inertia.WhenVisible
export const config = Inertia.config
export const createInertiaApp = Inertia.createInertiaApp
export const progress = Inertia.progress
export const router = Inertia.router
export const useForm = Inertia.useForm
export const useFormContext = Inertia.useFormContext
export const usePage = Inertia.usePage
export const usePoll = Inertia.usePoll
export const usePrefetch = Inertia.usePrefetch
export const useRemember = Inertia.useRemember
