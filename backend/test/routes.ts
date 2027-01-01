import 'reflect-metadata';
import { RequestMethod } from '@nestjs/common';
import { AppModule } from '../src/app.module';
import { PUBLIC } from '../src/health/health.controller';
import { SCREEN } from '../src/web/web.service';

export interface Route { method: string; path: string; handler: string; access: string | undefined; open: boolean; permission: string[][] | undefined }
const list = (value: unknown) => [value ?? ''].flat() as string[];

/** Every address NestJS answers, with what its controller says about who may open it. */
export function routes(): Route[] {
  const controllers = Reflect.getMetadata('controllers', AppModule) as (new () => unknown)[];
  return controllers.flatMap((controller) => {
    const proto = controller.prototype as Record<string, unknown>;
    // A second address for the same work inherits its handlers.
    const own = Object.getOwnPropertyDescriptors(proto); const shared = Object.getPrototypeOf(proto) as object;
    const members = shared === Object.prototype ? own : { ...Object.getOwnPropertyDescriptors(shared), ...own };
    return Object.entries(members).flatMap(([name, member]) => {
      const handler = member.value as object | undefined;
      if (name === 'constructor' || typeof handler !== 'function' || !Reflect.hasMetadata('path', handler)) return [];
      const read = (key: string): unknown => Reflect.getMetadata(key, handler) ?? Reflect.getMetadata(key, controller);
      return list(Reflect.getMetadata('path', controller)).flatMap((start) => list(Reflect.getMetadata('path', handler)).map((rest) => ({
        method: RequestMethod[Reflect.getMetadata('method', handler) as number]!, path: `/${start}/${rest}`.replace(/\/+/g, '/').replace(/(.)\/$/, '$1'), handler: `${controller.name}.${name}`,
        access: read(SCREEN) as string | undefined, open: read(PUBLIC) === true, permission: read('permission') as string[][] | undefined,
      })));
    });
  });
}
