import { Body, Controller, Delete, Get, HttpCode, Param, Post, Put, Patch, Query, Req } from '@nestjs/common';
import type { Request } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { BranchesService } from './branches.service';
import { CreateBranchDto, ListBranchesDto, UpdateBranchDto } from './dto/branch.dto';

@Controller('api/v1/branches')
export class BranchesController {
  constructor(private readonly branches: BranchesService) {}

  @Get() @RequirePermission('branches.view')
  list(@Req() req: Request, @Query() filters: ListBranchesDto) {
    return this.branches.list(req, filters);
  }

  @Post() @RequirePermission('branches.create')
  create(@Body() dto: CreateBranchDto) {
    return this.branches.create(dto);
  }

  @Put(':id') @RequirePermission('branches.edit')
  replace(@Param('id') id: string, @Body() dto: UpdateBranchDto) {
    return this.branches.update(BigInt(id), dto);
  }

  @Patch(':id') @RequirePermission('branches.edit')
  update(@Param('id') id: string, @Body() dto: UpdateBranchDto) {
    return this.branches.update(BigInt(id), dto);
  }

  @Delete(':id') @HttpCode(204) @RequirePermission('branches.delete')
  remove(@Param('id') id: string) {
    return this.branches.remove(BigInt(id));
  }
}
