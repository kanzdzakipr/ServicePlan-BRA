-- ============================================================================
-- Migration: Reconcile work_orders.downtime_minutes against real timestamps
-- Date: 2026-12-04
-- Purpose:
--   1. Populate downtime_minutes for Closed WOs (e.g. WO-PM-* Aug-Oct 2026)
--      that have valid start_at & closed_at timestamps but downtime_minutes = 0.
--   2. Correct Closed WOs whose legacy imported downtime_minutes wildly
--      diverges (> 60 min) from actual TIMESTAMPDIFF(MINUTE, start_at, closed_at).
--   3. Reset corrupted static downtime_minutes (> 44640 min / > 31 days) on
--      legacy unclosed Testing/Open WOs (closed_at IS NULL) that were
--      previously inflated by NOW() - reported_at snapshots.
-- Safe & idempotent: safe to re-run on sync_to_laragon.ps1.
-- ============================================================================

UPDATE `work_orders`
SET `downtime_minutes` = GREATEST(0, TIMESTAMPDIFF(MINUTE, COALESCE(`trouble_at`, `reported_at`), `closed_at`))
WHERE `status` = 'Closed'
  AND `is_downtime` = 1
  AND `closed_at` IS NOT NULL
  AND `closed_at` >= COALESCE(`trouble_at`, `reported_at`)
  AND (
      `downtime_minutes` = 0
      OR ABS(`downtime_minutes` - GREATEST(0, TIMESTAMPDIFF(MINUTE, COALESCE(`trouble_at`, `reported_at`), `closed_at`))) > 60
  );

UPDATE `work_orders`
SET `downtime_minutes` = 0
WHERE `status` NOT IN ('Closed', 'Cancelled')
  AND `is_downtime` = 1
  AND `closed_at` IS NULL
  AND `downtime_minutes` > 44640;
