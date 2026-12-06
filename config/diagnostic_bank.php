<?php

/**
 * The first-login reading check's curated bank: fixed, curriculum-coded texts, three per rung
 * (rungs 1 to 6; rung 0 is the letters, in config/diagnostic.php). The check is an assessment, so
 * every child on the same rung gets reviewed material rather than whatever a text generator
 * wrote that minute (the Phil-IRI itself uses graded passages, not generated ones). Nothing here
 * calls the generator, so "I'm Ready" opens the first item at once.
 *
 * Which curriculum code, grade, activity type and level each rung carries is in the `ladder`
 * of config/diagnostic.php; this file only holds the texts and the direction read aloud.
 *
 * How the texts were written (the basis a reviewer can check):
 *  - Words only from what the rung's curriculum code teaches: short vowel CVC words for rung 1
 *    (RL1PWS-I-5, EN2PWS-I-3); high-frequency words in short sentences for rung 2; Grade 2 sight
 *    words and longer sentences for rung 3 (EN2PWS-I-1); connected text read with accuracy and
 *    expression for rungs 4 to 6 (EN3CAT-I-1).
 *  - Length follows the rung: 5 to 7 words, 8 to 10, 11 to 14, then about 30, 60 and 100 words.
 *  - Key Stage 1 texts are about 70 percent narrative and 30 percent informational (MATATAG
 *    Reading and Literacy Grade 1 guide), so each of rungs 4 to 6 has two stories and one
 *    informational text.
 *  - Subjects are a child's own world (home, school, market, farm, beach, rain). No hard
 *    names, places or brands, and only English first names that a speech model hears reliably.
 *  - Each item was read back by two synthesized voices through the real scoring service, and an
 *    item that was not heard cleanly was reworded (see docs/HISTORY.md for the results).
 *
 * The stories of rungs 4 to 6 are the first check's Grade 1, 2 and 3 stories (config/diagnostic.php, `check`). Each has
 * five questions, the fewest Phil-IRI uses (5 to 8 per passage, Phil-IRI Manual 2018 p. 2), of the three kinds Phil-IRI
 * names (p. 24): two literal (the answer is in the story), two inferential (the child works it out from the story) and
 * one critical (the child judges or gives a view). Three choices each; `answer` must be one of them, word for word, and
 * it never leaves the server. Tara reads each question and its choices aloud (the teacher may read them, p. 16).
 *
 * STILL TO DO BEFORE THE THESIS RELIES ON IT: a Grade 1 and a Grade 2 teacher should review
 * the texts and the 45 questions. They were written by the team (the questions by Claude, December 2026), not by a
 * curriculum committee, and never tried with children.
 *
 * If a text is edited here, a NEW activity row is made for it the next time a check starts
 * (rows are found by their exact text), and the old row is left alone for the history of
 * the readings already saved against it.
 */
return [

    'phonics_easy' => [
        'direction' => 'Read the short words out loud.',
        'items' => [
            ['title' => 'Short Words A', 'kind' => 'Word list', 'text' => 'dog pig bus bed top bag'],
            ['title' => 'Short Words B', 'kind' => 'Word list', 'text' => 'fox box big run mud map'],
            ['title' => 'Short Words C', 'kind' => 'Word list', 'text' => 'cat map six leg fan log'],
        ],
    ],

    'phonics_medium' => [
        'direction' => 'Read the short sentences out loud.',
        'items' => [
            ['title' => 'Short Sentences A', 'kind' => 'Narrative', 'text' => 'I see a cat. The cat can run fast.'],
            ['title' => 'Short Sentences B', 'kind' => 'Narrative', 'text' => 'Mom has a red hat. It is on the bed.'],
            ['title' => 'Short Sentences C', 'kind' => 'Informational', 'text' => 'The sun is big. We sit in the shade.'],
        ],
    ],

    'phonics_hard' => [
        'direction' => 'Read the sentences out loud.',
        'items' => [
            ['title' => 'Longer Sentences A', 'kind' => 'Narrative', 'text' => 'My little brother has a big dog. They run and jump in the park.'],
            ['title' => 'Longer Sentences B', 'kind' => 'Narrative', 'text' => 'We went to the market with Grandma. She bought sweet bananas for us.'],
            ['title' => 'Longer Sentences C', 'kind' => 'Informational', 'text' => 'The rain fell on the tin roof. We stayed inside and played a game.'],
        ],
    ],

    'passage_easy' => [
        'direction' => 'Read the story out loud.',
        'items' => [
            ['title' => 'Ben and the Frog', 'kind' => 'Narrative', 'text' => 'Ben has a small pet frog. Every morning, he gives the frog a drink of water. The frog jumps in the bowl and splashes. Ben laughs and claps his hands.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'What pet does Ben have?', 'choices' => ['a frog', 'a cat', 'a fish'], 'answer' => 'a frog'],
                ['kind' => 'literal', 'question' => 'When does Ben give the frog water?', 'choices' => ['every morning', 'every night', 'on Sundays'], 'answer' => 'every morning'],
                ['kind' => 'inferential', 'question' => 'How does Ben feel when the frog splashes?', 'choices' => ['happy', 'sad', 'angry'], 'answer' => 'happy'],
                ['kind' => 'inferential', 'question' => 'Why does Ben give the frog water every day?', 'choices' => ['He takes care of it.', 'He wants it to go away.', 'He is cleaning the bowl.'], 'answer' => 'He takes care of it.'],
                ['kind' => 'critical', 'question' => 'What do you think of Ben?', 'choices' => ['He is kind to his pet.', 'He is mean to his pet.', 'He forgets his pet.'], 'answer' => 'He is kind to his pet.'],
            ]],
            ['title' => 'A Castle of Sand', 'kind' => 'Narrative', 'text' => 'A girl and her father go to the beach. They build a big castle of sand with a tower. Then the waves come and wash it away. The girl laughs and starts a new one.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'Where do the girl and her father go?', 'choices' => ['to the beach', 'to the park', 'to the market'], 'answer' => 'to the beach'],
                ['kind' => 'literal', 'question' => 'What washes the castle away?', 'choices' => ['the waves', 'the wind', 'a dog'], 'answer' => 'the waves'],
                ['kind' => 'inferential', 'question' => 'How does the girl feel when the castle is gone?', 'choices' => ['She is still happy.', 'She is very angry.', 'She is scared.'], 'answer' => 'She is still happy.'],
                ['kind' => 'inferential', 'question' => 'Why could the waves reach the castle?', 'choices' => ['It was close to the sea.', 'It was on a hill.', 'It was inside the house.'], 'answer' => 'It was close to the sea.'],
                ['kind' => 'critical', 'question' => 'What can we learn from the girl?', 'choices' => ['Try again when things go wrong.', 'Never go to the beach.', 'Stay away from sand.'], 'answer' => 'Try again when things go wrong.'],
            ]],
            ['title' => 'The Hen on the Farm', 'kind' => 'Informational', 'direction' => 'Read this out loud.', 'text' => 'A hen is a bird that lives on a farm. She lays eggs in a nest of soft straw. Baby birds hatch from the eggs. They stay close to their mother.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'Where does a hen live?', 'choices' => ['on a farm', 'in the sea', 'in a school'], 'answer' => 'on a farm'],
                ['kind' => 'literal', 'question' => 'What is the nest made of?', 'choices' => ['soft straw', 'hard rocks', 'paper'], 'answer' => 'soft straw'],
                ['kind' => 'inferential', 'question' => 'What do we call the baby birds of a hen?', 'choices' => ['chicks', 'kittens', 'puppies'], 'answer' => 'chicks'],
                ['kind' => 'inferential', 'question' => 'Why do the baby birds stay close to their mother?', 'choices' => ['to be safe', 'to go to school', 'to find the sea'], 'answer' => 'to be safe'],
                ['kind' => 'critical', 'question' => 'Why did the writer write this?', 'choices' => ['to teach us about hens', 'to make us laugh', 'to sell eggs'], 'answer' => 'to teach us about hens'],
            ]],
        ],
    ],

    'passage_medium' => [
        'direction' => 'Read the story out loud.',
        'items' => [
            ['title' => 'A Rainy Market Day', 'kind' => 'Narrative', 'text' => 'Sam and his sister go to the market with their mother. The market is full of fruit and fish. Sam carries a bag of sweet bananas. His sister helps to count the change. On the way home, it begins to rain, so they run under a big tree. They wait there until the rain stops. Then they walk home with smiles.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'Where do Sam and his sister go with their mother?', 'choices' => ['to the market', 'to the beach', 'to school'], 'answer' => 'to the market'],
                ['kind' => 'literal', 'question' => 'What does Sam carry?', 'choices' => ['a bag of sweet bananas', 'a box of fish', 'a basket of eggs'], 'answer' => 'a bag of sweet bananas'],
                ['kind' => 'inferential', 'question' => 'Why do they run under a big tree?', 'choices' => ['to stay dry', 'to pick fruit', 'to play a game'], 'answer' => 'to stay dry'],
                ['kind' => 'inferential', 'question' => 'What kind of children are Sam and his sister?', 'choices' => ['helpful', 'lazy', 'rude'], 'answer' => 'helpful'],
                ['kind' => 'critical', 'question' => 'What would you do if it rained on your way home?', 'choices' => ['Find a safe, dry place.', 'Play in the street.', 'Stand in the rain.'], 'answer' => 'Find a safe, dry place.'],
            ]],
            ['title' => 'Rice', 'kind' => 'Informational', 'direction' => 'Read this out loud.', 'text' => 'Many families eat rice every day. Rice gives us the energy we need to work and play. It grows in fields that are full of water. Farmers plant the small plants in lines. After a few months, the plants turn golden, and the farmers cut them. The grains are dried in the sun. Then they are cooked and served with fish or vegetables.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'Where does rice grow?', 'choices' => ['in fields full of water', 'in the sand', 'on tall trees'], 'answer' => 'in fields full of water'],
                ['kind' => 'literal', 'question' => 'What color do the rice plants turn?', 'choices' => ['golden', 'blue', 'red'], 'answer' => 'golden'],
                ['kind' => 'inferential', 'question' => 'Why are the grains dried in the sun?', 'choices' => ['so they can be kept and cooked', 'so they turn green', 'so they can grow again'], 'answer' => 'so they can be kept and cooked'],
                ['kind' => 'inferential', 'question' => 'What would happen to rice plants with no water?', 'choices' => ['They would not grow well.', 'They would grow faster.', 'They would turn into fish.'], 'answer' => 'They would not grow well.'],
                ['kind' => 'critical', 'question' => 'Why should we not waste rice?', 'choices' => ['Farmers work hard to grow it.', 'It is easy to make.', 'It grows everywhere.'], 'answer' => 'Farmers work hard to grow it.'],
            ]],
            ['title' => 'The Little Crab', 'kind' => 'Narrative', 'text' => 'A little crab lived on the beach by the sea. One day, the crab found a shiny shell and wanted it for a home. But the shell was too small. The crab looked and looked until it found a bigger one. It climbed inside and waved at the fish. Now the crab had a safe and happy home.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'Where did the little crab live?', 'choices' => ['on the beach by the sea', 'in a big tree', 'in a house'], 'answer' => 'on the beach by the sea'],
                ['kind' => 'literal', 'question' => 'What was wrong with the shiny shell?', 'choices' => ['It was too small.', 'It was too heavy.', 'It was broken.'], 'answer' => 'It was too small.'],
                ['kind' => 'inferential', 'question' => 'Why did the crab need a bigger shell?', 'choices' => ['It did not fit in the small one.', 'It wanted to sell it.', 'A fish asked for it.'], 'answer' => 'It did not fit in the small one.'],
                ['kind' => 'inferential', 'question' => 'Why did the crab wave at the fish?', 'choices' => ['It was happy with its new home.', 'It was scared of the fish.', 'It wanted food.'], 'answer' => 'It was happy with its new home.'],
                ['kind' => 'critical', 'question' => 'What does the story teach us?', 'choices' => ['Keep trying until you find what you need.', 'Never look for a home.', 'Small things are always best.'], 'answer' => 'Keep trying until you find what you need.'],
            ]],
        ],
    ],

    'passage_hard' => [
        'direction' => 'Read the story out loud.',
        'items' => [
            ['title' => 'Our Class Garden', 'kind' => 'Narrative', 'text' => 'Our class has a small garden behind the school. Every Monday, we water the plants and pull out the weeds. Last week, my friend Tom saw a tiny green tomato on the vine. He called us over to see it. We all gathered around and looked at it for a long time. We agreed to wait until it grew bigger. Today, the tomato was round and shiny, and our teacher said we could pick it. We cut it into small pieces so that everyone could have a taste. It was sweet and juicy. I felt proud of our hard work.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'Where is the class garden?', 'choices' => ['behind the school', 'at Tom\'s house', 'by the sea'], 'answer' => 'behind the school'],
                ['kind' => 'literal', 'question' => 'What did Tom see on the vine?', 'choices' => ['a tiny green tomato', 'a red flower', 'a big bug'], 'answer' => 'a tiny green tomato'],
                ['kind' => 'inferential', 'question' => 'Why did the class wait before picking the tomato?', 'choices' => ['It was not ready yet.', 'They forgot about it.', 'The teacher was away.'], 'answer' => 'It was not ready yet.'],
                ['kind' => 'inferential', 'question' => 'How did Tom feel when he saw the tomato?', 'choices' => ['excited', 'angry', 'sleepy'], 'answer' => 'excited'],
                ['kind' => 'critical', 'question' => 'What does the story show about working together?', 'choices' => ['Working together brings good results.', 'It is better to work alone.', 'Gardens are not fun.'], 'answer' => 'Working together brings good results.'],
            ]],
            ['title' => 'Where Rain Comes From', 'kind' => 'Informational', 'direction' => 'Read this out loud.', 'text' => 'The sun warms the water in the sea and the rivers. Some of the water rises up into the sky. Up in the sky, the air is cold, so the water turns back into tiny drops. These drops join together to make clouds. Plants, animals, and people all need this water to live. When the drops get too heavy, they fall down as rain. The rain flows into rivers and streams, and then back to the sea. Farmers need this rain to help their crops grow. This happens again and again, every day, all around the world.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'What warms the water in the sea?', 'choices' => ['the sun', 'the moon', 'the wind'], 'answer' => 'the sun'],
                ['kind' => 'literal', 'question' => 'What do the tiny drops join together to make?', 'choices' => ['clouds', 'rivers', 'rocks'], 'answer' => 'clouds'],
                ['kind' => 'inferential', 'question' => 'What would happen to the crops if no rain fell?', 'choices' => ['They would not grow well.', 'They would grow faster.', 'They would turn into clouds.'], 'answer' => 'They would not grow well.'],
                ['kind' => 'inferential', 'question' => 'Why does the writer say this happens again and again?', 'choices' => ['The water keeps going around.', 'Rain falls only once.', 'The sea is empty.'], 'answer' => 'The water keeps going around.'],
                ['kind' => 'critical', 'question' => 'Why should people take care of rivers and the sea?', 'choices' => ['All living things need the water.', 'Rivers are only for fish.', 'The sea is too big to matter.'], 'answer' => 'All living things need the water.'],
            ]],
            ['title' => 'The Red Kite', 'kind' => 'Narrative', 'text' => 'On a windy afternoon, Lily and her grandfather took a kite to the field. The kite was red and yellow, with a long tail. Grandfather held the string while Lily ran as fast as she could. The kite rose higher and higher above the trees. Then a strong wind pulled the string out of her hands. The kite sailed away over the hill. Lily watched it get smaller and smaller until it was just a tiny spot in the sky. She felt upset at first. But Grandfather smiled and said they could make a new one together.',
            'questions' => [
                ['kind' => 'literal', 'question' => 'Who went to the field with Lily?', 'choices' => ['her grandfather', 'her teacher', 'her sister'], 'answer' => 'her grandfather'],
                ['kind' => 'literal', 'question' => 'What colors was the kite?', 'choices' => ['red and yellow', 'blue and green', 'black and white'], 'answer' => 'red and yellow'],
                ['kind' => 'inferential', 'question' => 'Why did the kite look smaller and smaller?', 'choices' => ['It was going farther away.', 'It was shrinking.', 'It was falling apart.'], 'answer' => 'It was going farther away.'],
                ['kind' => 'inferential', 'question' => 'What kind of person is Grandfather?', 'choices' => ['kind and calm', 'angry and loud', 'lazy'], 'answer' => 'kind and calm'],
                ['kind' => 'critical', 'question' => 'What is a good thing to do after losing something you like?', 'choices' => ['Stay calm and try again.', 'Cry all day.', 'Blame someone else.'], 'answer' => 'Stay calm and try again.'],
            ]],
        ],
    ],

];
