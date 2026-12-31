import { Injectable } from '@nestjs/common';
import type { clients } from '@prisma/client';
import { ValidationError } from '../../common/errors';
import { StockService } from '../inventory/stock.service';
import { ClientScope } from './client-scope';
import { ClientRecords, Work } from './records.service';

/** Deleting clients and bringing them back, with the stock reserved for them: the events of App\Models\Client. */
@Injectable()
export class ClientRemoval {
  constructor(private readonly records: ClientRecords, private readonly stock: StockService, private readonly scope: ClientScope) {}

  /** A client with invoices or payments stays. */
  private async assertNoMoney({ tx }: Work, client: clients) {
    const where = { where: { client_id: client.id, deleted_at: null } };
    if ((await tx.payments.count(where)) || (await tx.invoices.count(where))) throw new ValidationError({ error: [`لا يمكن حذف العميل «${client.name}» لأن له فواتير أو دفعات في الحسابات.`] });
  }
  /** A deleted client reserves nothing. */
  private async release({ tx }: Work, client: clients) { for (const material of await tx.client_materials.findMany({ where: { client_id: client.id }, orderBy: { id: 'asc' } })) await this.stock.releaseMaterial(tx, material); }
  /** The numbers of the list follow one another without gaps. */
  private renumber = ({ tx }: Work) => tx.$executeRaw`update clients c set sort_order = n.place from (
    select id, row_number() over (order by sort_order, id) - 1 as place from clients where deleted_at is null and ${this.scope.own('clients')}) n where n.id = c.id and c.sort_order is distinct from n.place`;

  async remove(work: Work, rows: clients[]) {
    for (const client of rows) {
      await this.records.log(work, client.id, { action: 'client_deleted', description: 'تم حذف العميل' });
      await this.assertNoMoney(work, client);
      const now = this.records.now();
      await work.tx.clients.update({ where: { id: client.id }, data: { deleted_at: now, updated_at: now } });
      await this.release(work, client);
    }
    if (rows.length) await this.renumber(work);
  }

  /** Goes to the end of the list, and reserves what is still available of what it had. */
  async restore(work: Work, client: clients) {
    const { tx } = work;
    await tx.clients.update({ where: { id: client.id }, data: { updated_at: this.records.now(), deleted_at: null } });
    for (const material of await tx.client_materials.findMany({ where: { client_id: client.id }, orderBy: { id: 'asc' } })) {
      await this.stock.syncMaterial(tx, material);
      const { name, unit, tenant_id: tenant, warehouse_id: warehouse } = material;
      if (material.reserved_qty < Math.ceil(Number(material.available_qty)) - material.delivered_qty && (await this.stock.items(tx, name, unit, tenant, warehouse)).length) await this.stock.hold(tx, material, material.reserved_qty);
    }
    await tx.$executeRaw`update clients set sort_order = (select coalesce(max(sort_order) + 1, 0) from clients where deleted_at is null and ${this.scope.own('clients')}) where id = ${client.id}`;
  }

  /** Nothing of the client stays. */
  async erase(work: Work, client: clients) {
    await this.assertNoMoney(work, client);
    await this.release(work, client);
    await work.tx.clients.delete({ where: { id: client.id } });
    await this.renumber(work);
  }
}
