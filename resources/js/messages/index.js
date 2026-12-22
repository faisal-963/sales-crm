import kit from '../kit/messages.js';
import ar from './ar.js';
import en from './en.js';

export const messages = { en: { kit: kit.en, ...en }, ar: { kit: kit.ar, ...ar } };
