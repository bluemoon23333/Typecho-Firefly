import { codeToTokens, createShikiPrimitiveAsync } from 'shiki/core';
import { createOnigurumaEngine } from 'shiki/engine/oniguruma';
import light from 'shiki/themes/one-light.mjs';
import dark from 'shiki/themes/one-dark-pro.mjs';

export async function prepareEngine(wasm) {
  const instance = await createShikiPrimitiveAsync({themes:[light,dark],engine:createOnigurumaEngine(wasm)});
  return {instance,codeToTokens};
}
