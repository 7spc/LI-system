-- Two disposable organisations within one rolled-back fixture transaction.
BEGIN;
DO $$ BEGIN
 IF current_database()<>'li_browser_pilot_test' OR current_user<>'fixture_admin' THEN
  RAISE EXCEPTION 'Disposable owner fixture required';
 END IF;
END $$;
INSERT INTO public.organizations(id,type,display_name) VALUES
 ('01KD000000000000000000004A','laboratory','Synthetic A'),
 ('01KD000000000000000000004B','laboratory','Synthetic B');
SET LOCAL ROLE li_app;
DO $$
DECLARE
 a text := '01KD000000000000000000004A';
 b text := '01KD000000000000000000004B';
 org text;
 other text;
BEGIN
 FOREACH org IN ARRAY ARRAY[a,b] LOOP
  PERFORM set_config('li.organization_id',org,true);
  INSERT INTO laboratory_workspace.quality_events(organization_id,token,actor,kind,payload)
    VALUES(org,org,org,'device','synthetic');
  INSERT INTO laboratory_workspace.task_events(organization_id,token,actor,kind,member,task,revision,payload)
    VALUES(org,org,org,'assign',org,org,1,'synthetic');
 END LOOP;
 FOREACH org IN ARRAY ARRAY[a,b] LOOP
  other := CASE WHEN org=a THEN b ELSE a END;
  PERFORM set_config('li.organization_id',org,true);
  IF (SELECT count(*) FROM laboratory_workspace.quality_events WHERE organization_id IN (a,b))<>1
     OR (SELECT count(*) FROM laboratory_workspace.task_events WHERE organization_id IN (a,b))<>1
     OR EXISTS(SELECT FROM laboratory_workspace.task_events WHERE organization_id=other)
     OR EXISTS(SELECT FROM laboratory_workspace.quality_events WHERE organization_id=other)
  THEN RAISE EXCEPTION 'Cross-organisation read'; END IF;
  BEGIN
   INSERT INTO laboratory_workspace.quality_events(organization_id,token,actor,kind,payload)
    VALUES(other,org,org,'device','synthetic');
   RAISE EXCEPTION 'Cross-organisation write';
  EXCEPTION WHEN insufficient_privilege THEN NULL;
  END;
 END LOOP;
END $$;
ROLLBACK;
