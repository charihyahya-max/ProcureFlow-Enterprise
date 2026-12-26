<?php

return [
    'workflow_manager_roles' => array_filter(
        array_map(
            'trim',
            explode(',', env(
                'PROCUREFLOW_WORKFLOW_MANAGER_ROLES',
                'Organization Admin,Administrator,Admin,Procurement Officer'
            ))
        )
    ),
];
