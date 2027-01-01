import { Body, Controller, Delete, Get, Param, Patch, Post, Put, Query, Req, Res } from '@nestjs/common';
import type { Request, Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { WebService } from '../../web/web.service';
import { BranchesService } from './branches.service';
import { CreateBranchDto, ListBranchesDto, UpdateBranchDto } from './dto/branch.dto';

@Controller('api/v1/branches')
export class BranchesController {
  constructor(private readonly web: WebService, private readonly branches: BranchesService) {}

  @Get() @RequirePermission('branches.view')
  async list(@Res() _res: Response, @Req() req: Request, @Query() filters: ListBranchesDto) { return this.web.json(await this.branches.list(req, filters)); }

  @Post() @RequirePermission('branches.create')
  async create(@Res() _res: Response, @Body() dto: CreateBranchDto) { return this.web.json(await this.branches.create(dto), 201); }

  @Put(':id') @RequirePermission('branches.edit')
  async replace(@Res() _res: Response, @Param('id') id: string, @Body() dto: UpdateBranchDto) { return this.web.json(await this.branches.update(BigInt(id), dto)); }
  @Patch(':id') @RequirePermission('branches.edit')
  update(@Res() res: Response, @Param('id') id: string, @Body() dto: UpdateBranchDto) { return this.replace(res, id, dto); }

  @Delete(':id') @RequirePermission('branches.delete')
  async remove(@Res() _res: Response, @Param('id') id: string) { await this.branches.remove(BigInt(id)); return this.web.json(null, 204); }
}
