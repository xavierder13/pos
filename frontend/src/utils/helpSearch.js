// src/utils/helpSearch.js
//
// Helpers over config/helpGuide.js (same as the ERP's): which articles a user may read, a ranked search, the articles for a page,
// and the **bold** markup the articles use.

import { createElement, Fragment } from 'react';
import ARTICLES, { HELP_CATEGORIES } from '../config/helpGuide';

export const articleById = (id) => ARTICLES.find((a) => a.id === id);
export const categoryByKey = (key) => HELP_CATEGORIES.find((c) => c.key === key);

// the articles a user may read: no permissions = everyone; else any one of them (`can` lets the Administrator through)
export const visibleArticles = (can) => ARTICLES.filter((a) => !a.permissions?.length || a.permissions.some((p) => can(p)));

const plain = (text = '') => text.replace(/\*\*/g, '').toLowerCase();

// every piece of text in an article: steps may be strings or { title, text, to }; `sections` hold their own lists
const stepText = (s) => (typeof s === 'object' ? `${s.title} ${s.text ?? ''}` : s);
const blockText = (b) => [b.title, b.intro, ...(b.steps ?? []).map(stepText), ...(b.expected ?? []), ...(b.negative ?? []), ...(b.tips ?? [])];
const articleText = (a) => [a.summary, ...blockText(a), ...(a.sections ?? []).flatMap(blockText)].filter(Boolean);

// every word typed must appear somewhere in the article; title and keyword hits rank first
export const searchArticles = (articles, query) => {
  const words = query.toLowerCase().split(/\s+/).filter(Boolean);
  if (!words.length) return [];
  return articles
    .map((a) => {
      const title = a.title.toLowerCase();
      const keys = (a.keywords ?? []).join(' ').toLowerCase();
      const body = articleText(a).map(plain).join(' ');
      let score = 0;
      for (const w of words) {
        if (title.includes(w)) score += 5;
        else if (keys.includes(w)) score += 3;
        else if (body.includes(w)) score += 1;
        else return null;
      }
      return { article: a, score };
    })
    .filter(Boolean)
    .sort((x, y) => y.score - x.score || x.article.title.localeCompare(y.article.title))
    .map((r) => r.article);
};

// the articles about the page at `pathname`: the longest matching route prefix wins ('/' only matches the dashboard)
export const articlesForPath = (articles, pathname) => {
  let best = 0;
  const hits = [];
  for (const a of articles) {
    const routes = a.routes ?? (a.path ? [a.path] : []);
    for (const r of routes) {
      const match = r === '/' ? pathname === '/' : pathname === r || pathname.startsWith(`${r}/`);
      if (!match) continue;
      if (r.length > best) { best = r.length; hits.length = 0; }
      if (r.length === best && !hits.includes(a)) hits.push(a);
    }
  }
  return hits;
};

// "**bold** text" → React nodes
export const richText = (text = '') => text.split(/(\*\*[^*]+\*\*)/g).filter(Boolean).map((part, i) => (
  part.startsWith('**') && part.endsWith('**')
    ? createElement('strong', { key: i }, part.slice(2, -2))
    : createElement(Fragment, { key: i }, part)
));
