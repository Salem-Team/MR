import { Injectable } from '@nestjs/common';
import type { CurrentUser } from '../../auth/current-user';
import { currentUser } from '../../common/context';
import { round } from '../../common/numbers';
import { JOURNEY, STAGE_LABELS } from './stages';

export const INSPECTION_CARD = 'بطاقة معاينة';
export const CONTRACT_TYPE = 'عقد';
/** The files of the tab with what the client asked for. */
export const REQUIREMENT_TYPES = ['2d', '3d', 'فيديو', 'رسم كروكي', 'صور', INSPECTION_CARD];
/** Drawings have no type that their content tells, so these go by the file's ending. */
export const STAGE_FILES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'rar', 'dwg', 'dxf', 'skp', 'max', '3ds', 'obj', 'stl', 'fbx', 'glb'];
/** Laravel's public disk. */
export const fileUrl = (path: string) => `/storage/${path.replace(/^\/+/, '')}`;

/** A size as people read it. Laravel writes exactly 1024 of a unit of a client's file as it is, and that of a project's file as one of the next. */
export function fileSize(bytes: number | bigint, roundUp = false) {
  let [size, unit] = [Number(bytes), 0];
  while ((roundUp ? size >= 1024 : size > 1024) && unit < 3) { size /= 1024; unit++; }
  return `${round(size)} ${['B', 'KB', 'MB', 'GB'][unit]}`;
}

/** Files that carry amounts are kept from people who may not see any. */
@Injectable()
export class DocumentRules {
  /** seesFee: this user may see the visit fee of the client in question. */
  hiddenTypes(seesFee: boolean, user: CurrentUser = currentUser()): string[] {
    if (!user.isMoneyBlind) return [];
    return [
      ...(user.seesOffer ? [] : [JOURNEY.pricing!]), ...(user.canBoq() ? [] : [JOURNEY.boq!]), ...(user.seesOffer ? [] : [STAGE_LABELS.offer!, STAGE_LABELS.boq_pricing!]), ...(seesFee ? [] : [INSPECTION_CARD]), CONTRACT_TYPE,
    ];
  }
}
