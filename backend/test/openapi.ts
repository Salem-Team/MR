import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { routes } from './routes';

/** The API in OpenAPI: its addresses, who may call them and how. What a body holds is not described: the checks of the forms are code, not classes. */
export function openapi(): string {
  const paths: Record<string, Record<string, unknown>> = {};
  for (const route of routes().filter(({ path }) => /^\/(api|nest)\//.test(path) && !path.includes('*'))) {
    const names = [...route.path.matchAll(/:(\w+)/g)].map(([, name]) => name!);
    const permission = (route.permission ?? []).filter((any) => any.length);
    const path = (paths[route.path.replace(/:(\w+)/g, '{$1}')] ??= {});
    path[route.method.toLowerCase()] = {
      operationId: `${route.handler.replace('Controller.', '_')}_${route.path.replace(/\W+/g, '_')}`, tags: [route.handler.split('.')[0]!.replace(/Controller$/, '')],
      ...(names.length && { parameters: names.map((name) => ({ name, in: 'path', required: true, schema: { type: 'string' } })) }),
      security: route.open ? [] : [{ token: [] }],
      // Each list: one of them is enough, and every list has to be met.
      ...(permission.length && { 'x-permissions': permission }),
      responses: { 200: { description: 'Done' }, ...(!route.open && { 401: { description: 'Not signed in' }, 403: { description: 'Not allowed' } }), ...(route.method !== 'GET' && { 422: { description: 'The form has faults: errors by field' } }) },
    };
  }
  const sorted = Object.fromEntries(Object.entries(paths).sort(([a], [b]) => (a < b ? -1 : 1)));
  return `${JSON.stringify({ openapi: '3.1.0', info: { title: 'MR ERP API', version: '1' }, components: { securitySchemes: { token: { type: 'http', scheme: 'bearer' } } }, paths: sorted }, null, 1)}\n`;
}

if (require.main === module) writeFileSync(join(__dirname, '../../openapi.json'), openapi());
