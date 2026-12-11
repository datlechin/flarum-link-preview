// Search engines render pages with JavaScript, so without this check their
// renderers would ask the API for previews. Those requests fail (they carry
// no session for the CSRF check) and show up as 4xx crawl errors, and a
// preview of another site is nothing a forum page should be indexed for.
const CRAWLER = /bot\b|crawl|spider|slurp|mediapartners|google-inspectiontool|facebookexternalhit/i;

// Phones whose user agent happens to end a word in "bot".
const NOT_CRAWLER = /cubot/i;

export default function isCrawler(userAgent: string = navigator.userAgent): boolean {
  return CRAWLER.test(userAgent) && !NOT_CRAWLER.test(userAgent);
}
