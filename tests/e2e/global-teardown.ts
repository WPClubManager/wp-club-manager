/**
 * Global E2E teardown: deletes the shared dataset built by helpers/dataset.ts
 * and restores the options it changed.
 */

import { teardownDataset } from './helpers/dataset';

export default async function globalTeardown() {
	await teardownDataset();
}
