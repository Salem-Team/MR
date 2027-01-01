import tseslint from 'typescript-eslint';

export default tseslint.config({ ignores: ['src/web/route.umd.js'] }, ...tseslint.configs.recommendedTypeChecked, {
  languageOptions: { parserOptions: { project: './tsconfig.json', tsconfigRootDir: import.meta.dirname } },
}, {
  // @Res() tells Nest the handler answers by itself, even when it never touches the object.
  rules: { '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_', ignoreRestSiblings: true }] },
}, { files: ['test/parity/*.mjs', 'test/guard/*.mjs'], ...tseslint.configs.disableTypeChecked }, { files: ['test/**'], rules: { '@typescript-eslint/no-floating-promises': 'off' } });
