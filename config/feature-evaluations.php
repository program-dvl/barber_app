<?php

return [
    'client-management' => [
        'title' => 'What belongs in a salon client record?',
        'intro' => 'Use this field map to evaluate your current client cards or a software trial. These are fictional examples, not imported client data. The same record workflow can support barbers and other appointment businesses.',
        'columns' => [
            'Record',
            'Fictional example',
            'Check in ClipperDesk',
        ],
        'rows' => [
            [
                'Identity and contact details',
                'Alex Example shares a name with another client.',
                'Find the existing profile and review possible duplicates before adding or merging anyone.',
            ],
            [
                'Visit history',
                'Alex saw a different stylist at the previous appointment.',
                'Open the previous visit from the same client profile; keep the next booking linked to that person.',
            ],
            [
                'Preferences and consultation notes',
                'Confirm the agreed length before the next cut.',
                'Keep a general preference separate from a restricted note. Check author, date and who may read it.',
            ],
            [
                'Forms and files',
                'A consultation form changes after Alex submitted it.',
                'Review the saved answers and original wording. Check file access as reception and as an authorised professional.',
            ],
            [
                'Existing records',
                'A small sample CSV contains an invalid row and a possible duplicate.',
                'Review the import result before adding valid records. Do not assume photos, notes, appointments or payment history transfer with a contact CSV.',
            ],
        ],
        'boundary' => 'Choose this workflow for appointment history and business records. If clinical records, automated marketing campaigns or guaranteed regulatory compliance are essential, this page does not establish a fit.',
        'links' => [
            [
                'href' => '/help/articles/clients-notes',
                'label' => 'Read how notes and access work',
            ],
            [
                'href' => '/guides/salon-client-record-template',
                'label' => 'Print the client record template',
            ],
            [
                'href' => '/guides/salon-client-migration-rehearsal',
                'label' => 'Rehearse a client-record move',
            ],
        ],
    ],
    'calendar-and-walk-ins' => [
        'title' => 'Can this walk-in fit before the next booking?',
        'intro' => 'Work through a fictional 10:15 arrival needing 30 minutes of service and 5 minutes of turnaround. The whole 35-minute window matters. These examples illustrate a schedule check; they are not live availability or a promised waiting time.',
        'columns' => [
            'Schedule at 10:15',
            'Decision',
            'What to check',
        ],
        'rows' => [
            [
                'The requested barber has a 10:30 booking.',
                'Do not start the 35-minute service with that barber.',
                'The visit would run until 10:50 and overlap the existing appointment. Being free now is insufficient.',
            ],
            [
                'Another qualified barber is available until 11:00.',
                'Review that barber as an option.',
                'Check the full window, service assignment, breaks and any required space before saving. Confirm the choice with the client.',
            ],
            [
                'A required room or station is occupied until 10:40.',
                'Do not promise a 10:15 start.',
                'Staff availability alone does not make the required space available. Review the configured resource and a later time.',
            ],
            [
                'The client wants Friday afternoon rather than service now.',
                'Use the future-opening waitlist journey.',
                'A private offer is not a confirmed appointment. Acceptance must recheck current availability.',
            ],
        ],
        'boundary' => 'Walk-in times remain estimates. ClipperDesk does not promise a public queue kiosk, a general owner cancellation-waitlist dashboard, bulk campaigns or guaranteed filled appointments.',
        'links' => [
            [
                'href' => '/guides/barber-walk-in-handover-sheet',
                'label' => 'Print a walk-in handover sheet',
            ],
            [
                'href' => '/guides/service-timing-and-buffers',
                'label' => 'Plan service time and turnaround',
            ],
            [
                'href' => '/help/articles/appointments-waitlist',
                'label' => 'Read the future-opening waitlist journey',
            ],
        ],
    ],
];
