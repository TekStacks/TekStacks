<?php

return [

    // The NetBox device type library has no tagged releases, so a release is a commit. Moving to a newer one changes
    // both keys: the commit, and the sha256 of GitHub's zip of it.
    'library' => [
        'version' => '2648bfb4c53188aa4184007caab591d0a81d18dd',
        'sha256' => '678531406ca59342f7ff9b0c7dee5fb6c1267641bac7aa0b6504e2d4c42b6f03',
        'url' => 'https://codeload.github.com/netbox-community/devicetype-library/zip/{version}',
        'path' => storage_path('app/devicetype-library'),
    ],

];
