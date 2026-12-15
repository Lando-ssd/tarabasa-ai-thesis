import type { RosterLearner } from '../api';

/**
 * The words a teacher sees for the third Phil-IRI level. The panel found the manual's word ("Frustration") harsh beside a child's
 * name, so the screens say "Emerging" (the website reads it from config/reading_levels.php; this app is TypeScript and keeps
 * its own copy, and tests/Feature/ReadingLevelNamesTest.php fails if the two drift). The level's KEY does not change.
 */
export const EMERGING_WORD = 'Emerging';

/** The level's key: the server sends it as `levelBand`; an older server sends only the word, so both words are known here. */
export function bandKey(l: Pick<RosterLearner, 'level' | 'levelBand'>): string {
  if (l.levelBand) return l.levelBand;
  switch (l.level) {
    case 'Non-reader':
      return 'non';
    case EMERGING_WORD:
    case 'Frustration':
      return 'frustration';
    case 'Instructional':
      return 'instructional';
    case 'Independent':
      return 'independent';
    default:
      return 'unchecked';
  }
}

/** The reading group each level belongs to, the same split the website uses (Non-reader and Emerging share the first). */
export const GROUP_OF_BAND: Record<string, 'support' | 'instructional' | 'independent'> = {
  non: 'support',
  frustration: 'support',
  instructional: 'instructional',
  independent: 'independent',
};
