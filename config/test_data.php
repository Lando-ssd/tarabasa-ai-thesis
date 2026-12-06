<?php

/*
 * Test data for rehearsals and the demo (php artisan testdata, App\Services\TestDataService).
 *
 * EVERY NAME IS MADE UP. The accounts use the reserved example.com domain, so no stranger can ever receive their mail. The
 * reading history is invented to fill the screens: it is SAMPLE data and says nothing about how real children read. Say so when
 * showing it.
 *
 * The password and the child PIN are never written here (this repository is public). They come from the settings of the machine
 * that loads the data (TEST_DATA_PASSWORD, TEST_DATA_PIN).
 */
return [

    // "load" or "remove". Anything else, or nothing, does nothing. Read at every start of the live site (docker/entrypoint.sh).
    'action' => env('TEST_DATA'),
    'password' => env('TEST_DATA_PASSWORD'),
    'pin' => env('TEST_DATA_PIN'),

    // The only accounts this tool creates, and the only ones it will ever delete.
    'email_prefix' => 'tbtest.',
    'email_domain' => 'example.com',

    'school_name' => 'TaraBasa Test School',

    // The school year every made-up class belongs to: dates typed as a teacher would (DepEd's SY 2026-2027 opening and closing; found by
    // search only). Made-up teachers get the same row so their classes agree. After mid 2027 these classes read as a finished year: change the dates here.
    'school_year' => ['label' => '2026-2027', 'starts_on' => '2026-06-08', 'ends_on' => '2027-04-08'],

    // key => [first, last, grades handled, status]
    'teachers' => [
        'rosario' => ['Rosario', 'Mendoza', ['Grade 1', 'Grade 2'], 'Active'],
        'jose' => ['Jose', 'Villanueva', ['Grade 2', 'Grade 3'], 'Active'],
        'carmela' => ['Carmela', 'Aquino', ['Grade 1'], 'Pending'], // left waiting, so the Admin can approve live
    ],

    // key => [teacher, section, grade]. A class of non-readers (Rosal, Gumamela) and a class of readers are always separate.
    'classes' => [
        'rosal' => ['rosario', 'Rosal', 'Grade 1'],
        'sampaguita' => ['rosario', 'Sampaguita', 'Grade 1'],
        'ilang' => ['rosario', 'Ilang-Ilang', 'Grade 2'],
        'gumamela' => ['jose', 'Gumamela', 'Grade 2'],
        'narra' => ['jose', 'Narra', 'Grade 3'],
    ],

    // family key (also the children's last name) => the guardian's first name
    'families' => [
        'Santos' => 'Maria', 'dela Cruz' => 'Ramon', 'Garcia' => 'Liza', 'Reyes' => 'Rodrigo', 'Ramos' => 'Jenny',
        'Bautista' => 'Rodel', 'Fernandez' => 'Cristina', 'Castillo' => 'Noel', 'Rivera' => 'Marites', 'Navarro' => 'Arnel',
        'Torres' => 'Joy', 'Flores' => 'Dennis', 'Gonzales' => 'Maricel', 'Domingo' => 'Allan', 'Salazar' => 'Rowena',
        'Mercado' => 'Edwin',
    ],

    // A second guardian with no child yet, to show "link a child" with its code and PIN: [first, last]
    'second_guardian' => ['Pedro', 'Santos'],

    /*
     * [first, family, grade, class or null, rung (0 letters to 6) or null = no first check yet, readings]
     * readings: strong (two great readings), ready (needs ONE more great reading on the unread activity to move up), steady,
     * weak (the latest reading is low, so the teacher is alerted; one low reading never moves a child down), support (three
     * weak readings; non-readers only, who cannot be moved lower), new (checked only).
     */
    'children' => [
        ['Joshua', 'Ramos', 'Grade 1', 'rosal', 0, 'support'],
        ['Princess', 'Garcia', 'Grade 1', 'rosal', 0, 'support'],
        ['Kyle', 'Bautista', 'Grade 1', 'rosal', 0, 'steady'],
        ['Bea', 'Fernandez', 'Grade 1', 'rosal', 0, 'steady'],
        ['Miguel', 'Castillo', 'Grade 1', 'rosal', 0, 'strong'],
        ['Nicole', 'Rivera', 'Grade 1', 'rosal', 0, 'new'],
        // Word Builder (rung 1) is also a Non-reader: the first check ended on the words, so these two sit with the non-readers.
        ['Juan', 'dela Cruz', 'Grade 1', 'rosal', 1, 'steady'],
        ['Ashley', 'Navarro', 'Grade 1', 'rosal', 1, 'strong'],

        ['Nathaniel', 'Santos', 'Grade 1', 'sampaguita', 2, 'ready'],
        ['Daniel', 'Torres', 'Grade 1', 'sampaguita', 2, 'weak'],
        ['Andrea', 'Flores', 'Grade 1', 'sampaguita', 3, 'strong'],
        ['Ethan', 'Gonzales', 'Grade 1', 'sampaguita', 3, 'steady'],
        ['Jasmine', 'Domingo', 'Grade 1', 'sampaguita', 4, 'strong'],
        ['Francis', 'Salazar', 'Grade 1', 'sampaguita', 2, 'new'],

        ['Althea', 'Santos', 'Grade 2', 'ilang', 3, 'strong'],
        ['Angel', 'Garcia', 'Grade 2', 'ilang', 2, 'steady'],
        ['Mark', 'Reyes', 'Grade 2', 'ilang', 2, 'steady'],
        ['Jacob', 'Bautista', 'Grade 2', 'ilang', 4, 'strong'],
        ['Kimberly', 'Mercado', 'Grade 2', 'ilang', 3, 'steady'],
        ['Andrei', 'Navarro', 'Grade 2', 'ilang', 4, 'new'],

        ['John', 'Torres', 'Grade 2', 'gumamela', 0, 'support'],
        ['Trisha', 'Flores', 'Grade 2', 'gumamela', 0, 'steady'],
        ['Angelo', 'Domingo', 'Grade 2', 'gumamela', 0, 'steady'],
        ['Clarisse', 'Castillo', 'Grade 2', 'gumamela', 0, 'new'],

        // Independent readers first: they set the general level of the class (ClassLevel).
        ['Samantha', 'dela Cruz', 'Grade 3', 'narra', 5, 'strong'],
        ['James', 'Reyes', 'Grade 3', 'narra', 5, 'steady'],
        ['Angela', 'Bautista', 'Grade 3', 'narra', 5, 'strong'],
        ['Gabriel', 'Ramos', 'Grade 3', 'narra', 4, 'steady'],
        ['Carlo', 'Gonzales', 'Grade 3', 'narra', 4, 'strong'],
        ['Janine', 'Rivera', 'Grade 3', 'narra', 3, 'weak'],

        // Waiting for the live steps: no class yet.
        ['Sofia', 'Fernandez', 'Grade 1', null, 2, 'new'],    // a reader: add to Sampaguita
        ['Liam', 'Salazar', 'Grade 1', null, 0, 'new'],       // a non-reader: refused by Sampaguita, accepted by Rosal
        ['Alexa', 'Mercado', 'Grade 1', null, null, 'new'],   // no first reading check yet
    ],

    /*
     * Reading texts written by the team for the test data, three per step: A and B are assigned, C goes to the shared list.
     * Lengths follow config/activity_fit.php and config/progression.php.
     */
    'texts' => [
        0 => ['phonics_reading', [
            ['Sounds at Home', 'cat map sun hat pan'],
            ['Sounds at School', 'bag pen lid top mat'],
            ['Sounds Outside', 'hen log mud pot bug'],
        ]],
        1 => ['word_reading', [
            ['Short Words Pets', 'dog cat hen pig bug fish duck cow'],
            ['Short Words Things', 'cup bed pin log fan net bus box'],
            ['Short Words Food', 'egg jam nut fig ham bun yam pea'],
        ]],
        2 => ['sentence_reading', [
            ['The Cat and the Dog', 'The cat sat on a mat. The dog ran to the log. I see them.'],
            ['My Red Bag', 'I have a red bag. My pen is in it. I go to school.'],
            ['The Big Sun', 'The sun is big and hot. We sit by a tree. It is fun.'],
        ]],
        3 => ['sentence_reading', [
            ['A Rainy Day', 'The rain falls on our roof. Ben looks out of the window. He sees a frog jump into a puddle. Then he gets his boots.'],
            ['The Market', 'Mother goes to the market early. She buys fish and green leaves. I carry the small basket. We walk home before noon.'],
            ['Our Garden', 'We plant seeds in our small garden. Every morning I water the soil. Soon tiny leaves will come up. I am happy to wait.'],
        ]],
        4 => ['passage_reading', [
            ['The Lost Kite', 'Lina had a yellow kite. One windy afternoon the string slipped from her hand. The kite flew over the houses and landed in a mango tree. Her brother got a long stick and gently pulled it down. Lina thanked him and held on tightly.'],
            ['Feeding the Hens', 'Every morning Paolo helps his grandfather feed the hens. He scoops corn from a sack and spreads it on the ground. The hens run to him and peck quickly. When the bowl of water is empty, Paolo fills it again before school.'],
            ['A Visit to the River', 'On Saturday our family walked to the river. The water was clear and cool. We saw small fish hiding near the stones. Father showed us how to keep the place clean, so we picked up every wrapper before going home.'],
        ]],
        5 => ['passage_reading', [
            ['The School Garden', 'Our class started a garden behind the library. At first the soil was hard and full of stones. We worked in small groups to clear it, then mixed in dried leaves. After two weeks the first sprouts appeared. Each pupil now has a turn to water the plants, count the new leaves and write the date in our notebook so that we can see how fast they grow.'],
            ['The Helpful Neighbor', 'When the storm passed, branches covered the narrow road beside our house. Mang Tonyo brought his saw and began cutting them into smaller pieces. Soon other neighbors came to help carry the wood away. By noon the road was open again, and the children could walk to the store. Everyone agreed that the work felt lighter because they did it together.'],
            ['A Trip by Boat', 'Early on Monday, Rina and her aunt rode a boat to the nearby island. The sea was calm, and they could see the bottom in shallow places. Rina watched birds diving for fish while the boatman pointed to the lighthouse. When they arrived, they visited relatives, shared a simple lunch and returned before the waves grew strong in the afternoon.'],
        ]],
    ],

    // Shared list entries made from each step's text C: [teacher, grade, rung, price in pesos or 0 for free]
    'shared' => [
        ['rosario', 'Grade 1', 2, 35],  // paid: left locked for the demo checkout
        ['rosario', 'Grade 2', 3, 0],
        ['jose', 'Grade 3', 4, 50],
    ],

    /*
     * A second, larger set, so the screens look like a whole school: more teachers, each with whole classes. Built from the lists
     * below, always the same way (App\Services\TestDataService::morePlan), and added ON TOP of the accounts above. A teacher who
     * is already there is left exactly as they are, so nothing changed during a rehearsal is undone. Every name is made up.
     */
    'more' => [
        'children_per_class' => 12,

        // key => [first, last, status, [[section, grade, 'starters' (non-readers only) or 'readers']], grades when there is no class]
        'teachers' => [
            'pascual' => ['Elena', 'Pascual', 'Active', [['Rosas', 'Grade 1', 'starters'], ['Orchid', 'Grade 1', 'readers']]],
            'manalang' => ['Roberto', 'Manalang', 'Active', [['Camia', 'Grade 1', 'readers'], ['Santan', 'Grade 1', 'readers']]],
            'evangelista' => ['Grace', 'Evangelista', 'Active', [['Daisy', 'Grade 1', 'starters'], ['Lily', 'Grade 2', 'readers']]],
            'buenaventura' => ['Antonio', 'Buenaventura', 'Active', [['Adelfa', 'Grade 2', 'readers'], ['Waling-Waling', 'Grade 2', 'readers']]],
            'bacani' => ['Lourdes', 'Bacani', 'Active', [['Mabolo', 'Grade 2', 'starters'], ['Molave', 'Grade 2', 'readers']]],
            'tuazon' => ['Benjie', 'Tuazon', 'Active', [['Acacia', 'Grade 3', 'readers'], ['Yakal', 'Grade 3', 'readers']]],
            'concepcion' => ['Maribel', 'Concepcion', 'Active', [['Kamagong', 'Grade 3', 'readers'], ['Ipil', 'Grade 3', 'readers']]],
            'katigbak' => ['Noel', 'Katigbak', 'Active', [['Mahogany', 'Grade 3', 'readers'], ['Bamboo', 'Grade 2', 'readers']]],
            'lumibao' => ['Teresa', 'Lumibao', 'Pending', [], ['Grade 2']], // left waiting, so the Admin can approve live
            'santiago' => ['Ramil', 'Santiago', 'Pending', [], ['Grade 1', 'Grade 2']],
        ],

        // The steps (0 letters to 6) of a class of readers, by grade. Nobody sits two Phil-IRI levels from the middle of the
        // class, and where a class has Independent readers they are most of it (ClassLevel).
        'steps' => [
            'Grade 1' => [3, 2, 2, 2, 3, 2, 2, 3, 2, 2, 2, 3],
            'Grade 2' => [4, 3, 3, 2, 4, 3, 2, 3, 4, 2, 3, 3],
            'Grade 3' => [5, 5, 4, 5, 5, 3, 5, 4, 5, 3, 5, 4],
        ],
        'readings' => [
            'readers' => ['strong', 'steady', 'steady', 'weak', 'strong', 'new', 'steady', 'strong', 'steady', 'ready', 'steady', 'new'],
            'starters' => ['support', 'steady', 'strong', 'steady', 'new', 'support', 'steady', 'steady', 'strong', 'new', 'steady', 'support'],
        ],

        // [teacher, grade, rung, price in pesos or 0 for free]
        'shared' => [
            ['pascual', 'Grade 1', 0, 0],
            ['manalang', 'Grade 1', 1, 25],
            ['concepcion', 'Grade 3', 5, 40],
        ],

        'guardian_names' => [
            'Ana', 'Ben', 'Carla', 'Dante', 'Elsa', 'Felix', 'Gina', 'Hector', 'Irma', 'Jun',
            'Karen', 'Leo', 'Mila', 'Nestor', 'Olive', 'Pia', 'Queenie', 'Rene', 'Susan', 'Tony',
            'Ursula', 'Vic', 'Wilma', 'Xander', 'Yolanda', 'Zaldy', 'Divina', 'Efren', 'Fe', 'Gerry',
            'Helen',
        ],
        'family_names' => [
            'Aguilar', 'Alvarez', 'Andrade', 'Bacalso', 'Cabrera', 'Cortez', 'Dizon', 'Enriquez', 'Espinosa', 'Gallardo',
            'Herrera', 'Ibarra', 'Jimenez', 'Labrador', 'Lacson', 'Lim', 'Manalo', 'Marquez', 'Medina', 'Miranda',
            'Morales', 'Ocampo', 'Ortega', 'Padilla', 'Pangilinan', 'Perez', 'Quiambao', 'Robles', 'Rosales', 'Sandoval',
            'Sarmiento', 'Suarez', 'Tolentino', 'Valdez', 'Valencia', 'Vergara', 'Villareal', 'Yap', 'Zamora', 'Abad',
            'Barrios', 'Carpio', 'Delgado', 'Fajardo', 'Galang', 'Hidalgo', 'Javier',
        ],
        'child_names' => [
            'Aaliyah', 'Adrian', 'Aiden', 'Alexis', 'Alyssa', 'Amara', 'Andres', 'Anika', 'Arjay', 'Bianca',
            'Brylle', 'Caleb', 'Cedric', 'Chloe', 'Christian', 'Czarina', 'Dave', 'Denise', 'Dominic', 'Elijah',
            'Ella', 'Erica', 'Ezekiel', 'Faith', 'Franz', 'Gwen', 'Hannah', 'Ian', 'Isabel', 'Ivan',
            'Jairus', 'Janelle', 'Jasper', 'Jericho', 'Joaquin', 'Julia', 'Kaye', 'Kenji', 'Kian', 'Lance',
            'Lea', 'Liana', 'Lorenz', 'Louise', 'Lucas', 'Maxine', 'Mika', 'Nash', 'Neil', 'Nina',
            'Oliver', 'Paula', 'Quinn', 'Rafael', 'Raine', 'Rhian', 'Rico', 'Sean', 'Shane', 'Sophia',
            'Tristan', 'Vince', 'Xian', 'Yana', 'Zion', 'Zoe',
        ],
    ],
];
