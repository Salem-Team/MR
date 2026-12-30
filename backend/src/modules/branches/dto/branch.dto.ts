import { Bool, Email, Exists, Int, Nullable, Required, Sometimes, Text, Unique } from '../../../common/validation';

export class ListBranchesDto {
  @Nullable() @Text(255) search?: string | null;
  @Sometimes() @Int(1, 100) per_page?: string;
  @Nullable() @Bool() is_active?: string | null;
}

class BranchFields {
  @Nullable() @Text(50) @Unique('branches') code?: string | null;
  @Nullable() @Text() description?: string | null;
  @Nullable() @Text(500) address?: string | null;
  @Nullable() @Text(50) phone?: string | null;
  @Nullable() @Email() @Text(255) email?: string | null;
  @Nullable() @Text(255) manager_name?: string | null;
  @Nullable() @Exists('users') manager_id?: string | number | null;
  @Sometimes() @Bool() is_active?: boolean | number | string;
  @Nullable() @Text() notes?: string | null;
}

export class CreateBranchDto extends BranchFields {
  @Required() @Text(255) name!: string;
}

export class UpdateBranchDto extends BranchFields {
  @Sometimes() @Required() @Text(255) name?: string;
}
