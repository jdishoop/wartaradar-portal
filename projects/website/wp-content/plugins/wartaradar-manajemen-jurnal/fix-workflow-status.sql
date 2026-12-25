-- SQL Script to fix workflow status for published posts
-- Run this on your WordPress database

-- Step 1: Update workflow status to 'published' for posts that are already published but have draft status
UPDATE wp_postmeta 
SET meta_value = 'published' 
WHERE meta_key = '_wartaradar_workflow_status' 
AND meta_value = 'draft' 
AND post_id IN (
    SELECT ID FROM wp_posts 
    WHERE post_type = 'post' AND post_status = 'publish'
);

-- Step 2: Add workflow status metadata for posts that are published but don't have the meta key yet
INSERT INTO wp_postmeta (post_id, meta_key, meta_value) 
SELECT ID, '_wartaradar_workflow_status', 'published' 
FROM wp_posts 
WHERE post_type = 'post' 
AND post_status = 'publish' 
AND ID NOT IN (
    SELECT post_id FROM wp_postmeta 
    WHERE meta_key = '_wartaradar_workflow_status'
);