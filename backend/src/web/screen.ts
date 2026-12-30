import { SetMetadata } from '@nestjs/common';
import { Access, NO_CSRF, SCREEN } from './web.service';

export const Screen = (access: Access) => SetMetadata(SCREEN, access);
export const NoCsrf = () => SetMetadata(NO_CSRF, true);
