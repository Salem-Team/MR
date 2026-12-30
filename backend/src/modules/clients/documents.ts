import { Injectable } from '@nestjs/common';
import type { CurrentUser } from '../../auth/current-user';
import { currentUser } from '../../common/context';
import { JOURNEY, STAGE_LABELS } from './stages';

export const INSPECTION_CARD = 'بطاقة معاينة';
export const CONTRACT_TYPE = 'عقد';
/** Laravel's public disk. */
export const fileUrl = (path: string) => `/storage/${path.replace(/^\/+/, '')}`;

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
