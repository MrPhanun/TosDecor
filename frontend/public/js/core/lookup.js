/** id/label lists for <select> inputs (/api/lookup/*), cached until something is saved. */
import { api } from './http.js';

const cache = {};
export const lookup = async (name) => (cache[name] ||= await api('/lookup/' + name));
export const clearLookups = () => Object.keys(cache).forEach((k) => delete cache[k]);
