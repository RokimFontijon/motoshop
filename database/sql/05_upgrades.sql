-- =====================================================================
-- 05_upgrades.sql  (COMP 018: two more triggers for the upgrade)
--
-- Executed by migration 2026_12_13_000013. Safe to run again by hand:
--
--     psql -U shop_owner -d motorshop -f database/sql/05_upgrades.sql
-- =====================================================================


-- ---------------------------------------------------------------------
-- Helper: the logged-in user's id, but only if that user really exists.
-- (app.user_id is set by the SetDatabaseSession middleware. In a seeder
-- or psql it is empty, so this returns NULL.)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION app_existing_user_id() RETURNS bigint
LANGUAGE sql STABLE
AS $$ SELECT id FROM users WHERE id = app_user_id() $$;


-- ---------------------------------------------------------------------
-- 1. STOCK TRIGGER, upgraded: same rules as before (01_db_objects.sql),
--    and now every change is also written to stock_movements, so each
--    part has a full history: delivered, used in JO-00012, returned...
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_adjust_part_stock() RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_diff      integer;
    v_stock     integer;
    v_job_id    bigint;
    v_note      text;
BEGIN
    IF TG_OP = 'INSERT' THEN
        -- Lock the part row so two mechanics cannot take the last item at once.
        IF (SELECT stock_qty FROM parts WHERE id = NEW.part_id FOR UPDATE) < NEW.quantity THEN
            RAISE EXCEPTION 'Not enough stock for part id % (requested %)', NEW.part_id, NEW.quantity
                USING ERRCODE = 'check_violation';
        END IF;
        UPDATE parts SET stock_qty = stock_qty - NEW.quantity WHERE id = NEW.part_id
            RETURNING stock_qty INTO v_stock;
        INSERT INTO stock_movements (part_id, job_order_id, user_id, type, quantity, stock_after, note)
        VALUES (NEW.part_id, NEW.job_order_id, app_existing_user_id(), 'used', -NEW.quantity, v_stock, NULL);
        RETURN NEW;

    ELSIF TG_OP = 'UPDATE' THEN
        -- Give back the old quantity, then take the new one.
        UPDATE parts SET stock_qty = stock_qty + OLD.quantity WHERE id = OLD.part_id;
        UPDATE parts SET stock_qty = stock_qty - NEW.quantity WHERE id = NEW.part_id
            RETURNING stock_qty INTO v_stock;

        -- Log only the net change (for example 2 pcs -> 5 pcs = 3 more used).
        v_diff := NEW.quantity - OLD.quantity;
        IF NEW.part_id = OLD.part_id AND v_diff <> 0 THEN
            INSERT INTO stock_movements (part_id, job_order_id, user_id, type, quantity, stock_after, note)
            VALUES (NEW.part_id, NEW.job_order_id, app_existing_user_id(),
                    CASE WHEN v_diff > 0 THEN 'used' ELSE 'returned' END, -v_diff, v_stock, NULL);
        END IF;
        RETURN NEW;

    ELSE
        -- DELETE: give the quantity back to stock.
        UPDATE parts SET stock_qty = stock_qty + OLD.quantity WHERE id = OLD.part_id
            RETURNING stock_qty INTO v_stock;

        -- When the whole job order is being deleted, its row is already gone,
        -- so the movement cannot point to it any more.
        SELECT id INTO v_job_id FROM job_orders WHERE id = OLD.job_order_id;
        IF v_job_id IS NULL THEN
            v_note := 'Job order #' || OLD.job_order_id || ' was deleted';
        END IF;

        INSERT INTO stock_movements (part_id, job_order_id, user_id, type, quantity, stock_after, note)
        VALUES (OLD.part_id, v_job_id, app_existing_user_id(), 'returned', OLD.quantity, v_stock, v_note);
        RETURN OLD;
    END IF;
END;
$$;
-- The trigger itself (trg_job_order_parts_stock) already points to this
-- function, so replacing the function is enough.


-- ---------------------------------------------------------------------
-- 2. STATUS TIMELINE TRIGGER
--
-- Every time a job order is created or its status changes
-- (pending -> ongoing -> completed -> released), one row is added to
-- job_order_status_logs with who did it and when. Because it is a trigger,
-- the timeline cannot be skipped or faked by the application.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_log_job_order_status() RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    IF TG_OP = 'UPDATE' AND NEW.status IS NOT DISTINCT FROM OLD.status THEN
        RETURN NEW;   -- something else changed, not the status
    END IF;

    INSERT INTO job_order_status_logs (job_order_id, from_status, to_status, changed_by)
    VALUES (NEW.id,
            CASE WHEN TG_OP = 'UPDATE' THEN OLD.status END,
            NEW.status,
            app_existing_user_id());
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_job_orders_status_log ON job_orders;
CREATE TRIGGER trg_job_orders_status_log
    AFTER INSERT OR UPDATE OF status ON job_orders
    FOR EACH ROW EXECUTE FUNCTION fn_log_job_order_status();
