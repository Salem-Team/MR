<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Deployment manifest API token
    |--------------------------------------------------------------------------
    | GET /api/deployment/manifest with header X-Deploy-Info-Token: <token>
    | Returns git_sha, deployed_at, vite_manifest_sha256 from storage/app/deployment_info.json
    | (written by deployment/deploy-atomic.sh). Empty token disables the route (404).
    */
    'info_token' => env('DEPLOY_INFO_TOKEN'),

];
