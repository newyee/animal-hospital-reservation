import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript';
import skipFormatting from 'eslint-config-prettier/flat';
import pluginVue from 'eslint-plugin-vue';
import { globalIgnores } from 'eslint/config';

// 画面側のコードから、間違いやすい書き方を見つける。
// 空白や改行などの見た目は Prettier に任せる（skipFormatting）。
export default defineConfigWithVueTs(
    globalIgnores(['bootstrap/**', 'public/**', 'storage/**', 'vendor/**']),
    pluginVue.configs['flat/recommended'],
    vueTsConfigs.recommended,
    skipFormatting,
);
