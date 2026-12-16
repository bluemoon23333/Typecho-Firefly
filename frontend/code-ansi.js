import { flatTokenVariants, tokenizeAnsiWithTheme } from 'shiki/core';
import { ansi } from './code-colors.json';

export function ansiTokens(source) {
  const lightLines = tokenizeAnsiWithTheme(ansi.light,source);
  const darkLines = tokenizeAnsiWithTheme(ansi.dark,source);
  return lightLines.map((line,i)=>line.map((token,j)=>flatTokenVariants({
    content: token.content,
    variants: {light:token,dark:darkLines[i][j]},
  },['light','dark'],'--ff-code-',false)));
}
