<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

$dryRun = in_array('--dry-run', $argv, true);
$confirmed = in_array('--confirm-reset', $argv, true);

if (!$dryRun && !$confirmed) {
    fwrite(STDERR, "Refusing to reset data. Re-run with --confirm-reset (or --dry-run to validate only).\n");
    exit(2);
}

$root = dirname(__DIR__);
require_once $root . '/core/Environment.php';
\Core\Environment::load($root . '/.env');
$demoVideoPath = 'assets/videos/demo-black-screen-10min.mp4';
$demoVideoFile = $root . '/public/' . $demoVideoPath;
if (
    !is_file($demoVideoFile)
    || filesize($demoVideoFile) !== 10474592
    || hash_file('sha256', $demoVideoFile) !== 'a5d6c3906b733e653cccd98395921649fdcaa7070f3b3b33b5245e4400272829'
) {
    fwrite(STDERR, "Required 10-minute demo MP4 is missing or does not match the supplied video.\n");
    exit(2);
}
$databaseConfig = require $root . '/config/database.php';
if (($databaseConfig['database'] ?? null) !== 'video_lms') {
    fwrite(STDERR, "Refusing to continue: configured database is not video_lms.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        "mysql:host={$databaseConfig['host']};port={$databaseConfig['port']};dbname={$databaseConfig['database']};charset={$databaseConfig['charset']}",
        $databaseConfig['username'],
        $databaseConfig['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $activeDatabase = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($activeDatabase !== 'video_lms') {
        throw new RuntimeException('Active database connection is not video_lms.');
    }

    $tables = $pdo->query(
        "SELECT TABLE_NAME FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
    )->fetchAll(PDO::FETCH_COLUMN);
    $requiredTables = [
        'roles', 'permissions', 'role_permissions', 'users', 'user_profiles',
        'instructor_students', 'course_categories', 'lesson_categories',
        'question_categories', 'courses', 'course_category_relations',
        'lessons', 'course_lessons', 'question_types', 'questions',
        'question_options', 'question_hotspots', 'question_puzzle_pieces',
        'question_media', 'question_answers', 'lesson_questions',
        'subscription_plans', 'subscription_features', 'course_enrollments',
        'course_reviews', 'student_lesson_progress', 'student_course_progress',
        'student_learning_activity', 'certificates', 'notifications',
        'admin_settings',
    ];
    $missingTables = array_values(array_diff($requiredTables, $tables));
    if ($missingTables) {
        throw new RuntimeException('Required schema tables are missing: ' . implode(', ', $missingTables));
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Preflight failed: {$e->getMessage()}\n");
    exit(1);
}

function demoInsert(PDO $pdo, string $table, array $values): int
{
    if (!preg_match('/^[a-z_]+$/', $table)) {
        throw new InvalidArgumentException('Invalid table name.');
    }
    $columns = array_keys($values);
    foreach ($columns as $column) {
        if (!preg_match('/^[a-z_]+$/', $column)) {
            throw new InvalidArgumentException('Invalid column name.');
        }
    }
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $columns) . '`) VALUES ('
        . implode(', ', array_fill(0, count($columns), '?')) . ')';
    $statement = $pdo->prepare($sql);
    $statement->execute(array_values($values));
    return (int)$pdo->lastInsertId();
}

function demoValue(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}

function demoSlug(string $value): string
{
    $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $value), '-'));
    return $slug;
}

function demoImagePng(string $style): string
{
    $width = $style === 'grid' ? 320 : 96;
    $height = $style === 'grid' ? 180 : 96;
    $colors = [
        'blue' => [45, 93, 150],
        'yellow' => [250, 203, 70],
        'red' => [205, 74, 67],
        'green' => [70, 145, 105],
    ];
    $targetColor = $colors[$style] ?? null;
    $pixels = '';

    for ($y = 0; $y < $height; $y++) {
        $pixels .= "\0";
        for ($x = 0; $x < $width; $x++) {
            $rgb = [255, 255, 255];
            if ($style === 'grid') {
                if ($x >= 20 && $x < 145 && $y >= 22 && $y < 78) {
                    $rgb = $colors['blue'];
                } elseif ($x >= 175 && $x < 300 && $y >= 22 && $y < 78) {
                    $rgb = $colors['yellow'];
                } elseif ($x >= 20 && $x < 145 && $y >= 102 && $y < 158) {
                    $rgb = $colors['red'];
                } elseif ($x >= 175 && $x < 300 && $y >= 102 && $y < 158) {
                    $rgb = $colors['green'];
                }
            } elseif ($targetColor !== null && $x >= 12 && $x < $width - 12 && $y >= 12 && $y < $height - 12) {
                $rgb = $targetColor;
            }
            $pixels .= pack('C3', $rgb[0], $rgb[1], $rgb[2]);
        }
    }

    $chunk = static function (string $type, string $data): string {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    };
    $png = "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        . $chunk('IDAT', gzcompress($pixels, 9))
        . $chunk('IEND', '');
    $dimensions = getimagesizefromstring($png);
    if ($dimensions === false || $dimensions[0] !== $width || $dimensions[1] !== $height || $dimensions['mime'] !== 'image/png') {
        throw new RuntimeException('Generated question image failed PNG validation.');
    }
    return $png;
}

function demoImageAssets(string $root, bool $writeFiles): array
{
    $directory = $root . '/uploads/questions';
    $paths = [];
    foreach (['grid', 'blue', 'yellow', 'red', 'green'] as $style) {
        $content = demoImagePng($style);
        $name = md5('video-lms-demo-' . $style) . '.png';
        $relative = 'questions/' . $name;
        $absolute = $directory . '/' . $name;

        if ($writeFiles) {
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException('Unable to create uploads/questions.');
            }
            if (is_file($absolute) && hash_file('sha256', $absolute) !== hash('sha256', $content)) {
                $name = bin2hex(random_bytes(16)) . '.png';
                $relative = 'questions/' . $name;
                $absolute = $directory . '/' . $name;
            }
            if (!is_file($absolute) && file_put_contents($absolute, $content, LOCK_EX) === false) {
                throw new RuntimeException('Unable to write a generated question image.');
            }
        }

        $paths[$style] = $relative;
    }
    return $paths;
}

$catalog = [
    ['title' => 'Class 8 Maths: Numbers', 'category' => 'maths', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Rational numbers', 'Squares and square roots', 'Cubes and cube roots', 'Exponents', 'Percentages']],
    ['title' => 'Class 8 Maths: Algebra', 'category' => 'maths', 'instructor' => 2, 'level' => 'beginner', 'topics' => ['Variables and terms', 'Adding expressions', 'Linear equations', 'Multiplying expressions', 'Identities and factors']],
    ['title' => 'Class 8 Maths: Shapes and Data', 'category' => 'maths', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Quadrilaterals', 'Area', 'Volume', 'Reading data', 'Mean and probability']],
    ['title' => 'Class 8 Science: Living World', 'category' => 'science', 'instructor' => 2, 'level' => 'beginner', 'topics' => ['Cells', 'Microorganisms', 'Crop production', 'Conservation', 'Reproduction in animals']],
    ['title' => 'Class 8 Science: Physics', 'category' => 'science', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Force and pressure', 'Friction', 'Sound', 'Light', 'Electric current']],
    ['title' => 'Class 8 Science: Chemistry', 'category' => 'science', 'instructor' => 2, 'level' => 'beginner', 'topics' => ['Matter', 'Metals and non-metals', 'Combustion', 'Coal and petroleum', 'Acids and bases']],
    ['title' => 'Class 8 English: Grammar', 'category' => 'english', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Nouns and pronouns', 'Verbs', 'Tenses', 'Adjectives and adverbs', 'Punctuation']],
    ['title' => 'Class 8 English: Words', 'category' => 'english', 'instructor' => 2, 'level' => 'beginner', 'topics' => ['Synonyms', 'Antonyms', 'Prefixes and suffixes', 'One word answers', 'Idioms']],
    ['title' => 'Class 8 English: Reading and Writing', 'category' => 'english', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Main idea', 'Paragraphs', 'Letter writing', 'Story writing', 'Speaking and listening']],
    ['title' => 'Class 8 Social Science: History', 'category' => 'social', 'instructor' => 2, 'level' => 'beginner', 'topics' => ['Sources of history', 'Trade to territory', 'Revolt of 1857', 'Freedom movement', 'Social reformers']],
    ['title' => 'Class 8 Social Science: Geography', 'category' => 'social', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Resources', 'Land, soil and water', 'Agriculture', 'Industries', 'Maps and India']],
    ['title' => 'Class 8 Social Science: Civics', 'category' => 'social', 'instructor' => 2, 'level' => 'beginner', 'topics' => ['The Constitution', 'Parliament', 'Courts', 'Equality', 'Local government']],
    ['title' => 'Class 8 Computer: Basics', 'category' => 'computer', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Parts of a computer', 'Memory and storage', 'Operating system', 'Spreadsheets', 'Presentations']],
    ['title' => 'Class 8 Computer: Internet Safety', 'category' => 'computer', 'instructor' => 2, 'level' => 'beginner', 'topics' => ['The internet', 'Passwords', 'Email', 'Online behaviour', 'Viruses and safety']],
    ['title' => 'Class 8 Computer: Coding', 'category' => 'computer', 'instructor' => 1, 'level' => 'beginner', 'topics' => ['Algorithms', 'Programming basics', 'Variables', 'Loops', 'Conditions']],
];

$courseDescriptions = [
    'maths' => 'Practise Class 8 maths with easy examples.',
    'science' => 'Explore Class 8 science from daily life.',
    'english' => 'Improve grammar, words, reading and writing.',
    'social' => 'Learn about history, geography and civics.',
    'computer' => 'Learn computer basics, safety and coding.',
];
$topicsByCategory = [
    'maths' => ['Read the question carefully.', 'Solve one step at a time.', 'Check your answer.'],
    'science' => ['Observe things around you.', 'Ask why and how.', 'Connect the idea to daily life.'],
    'english' => ['Read the sentence fully.', 'Look at how each word is used.', 'Practise with your own examples.'],
    'social' => ['Notice who, where and when.', 'Connect the facts to today.', 'Revise key words.'],
    'computer' => ['Learn what each part does.', 'Think in small steps.', 'Stay safe while using computers.'],
];

// Each line: question|right answer|wrong|wrong|wrong. Three lines per lesson.
$questionBank = [
    [ // Class 8 Maths: Numbers
        [
            'Which is a rational number?|3/4|Root 2|Pi|Root 3',
            'What is the additive inverse of 5?|-5|5|1/5|0',
            'What is 1/2 + 1/4?|3/4|2/6|1/6|1/8',
        ],
        [
            'What is the square of 7?|49|14|27|77',
            'What is the square root of 81?|9|8|7|18',
            'Which is a perfect square?|36|20|45|50',
        ],
        [
            'What is the cube of 3?|27|9|6|33',
            'What is the cube root of 64?|4|8|16|32',
            'Which is a perfect cube?|125|100|50|36',
        ],
        [
            'What is 2 to the power 4?|16|8|6|24',
            'What is any non-zero number to the power 0?|1|0|The number itself|10',
            'What is 10 to the power 3?|1000|30|100|13',
        ],
        [
            'What is 50 percent of 200?|100|50|150|250',
            'What is 1/4 as a percentage?|25 percent|40 percent|4 percent|14 percent',
            'A 100 rupee bag has 10 percent off. What is the price?|90 rupees|110 rupees|80 rupees|10 rupees',
        ],
    ],
    [ // Class 8 Maths: Algebra
        [
            'In 3x + 2, which is the variable?|x|3|2|The plus sign',
            'How many terms are in 4a + 5b?|2|1|4|9',
            'What is the coefficient of y in 7y?|7|y|1|0',
        ],
        [
            'What is 2x + 3x?|5x|6x|5|x',
            'What is 9m - 4m?|5m|13m|36m|5',
            'Which are like terms?|4x and 9x|4x and 4y|3 and 3a|a and b',
        ],
        [
            'If x + 5 = 12, what is x?|7|17|5|12',
            'If 3x = 15, what is x?|5|12|18|45',
            'If x - 4 = 6, what is x?|10|2|24|6',
        ],
        [
            'What is 2(x + 3)?|2x + 6|2x + 3|x + 6|5x',
            'What is x times x?|x squared|2x|x|0',
            'What is 3a times 4?|12a|7a|34a|12',
        ],
        [
            'What is a common factor of 6x and 9?|3|6|9|x',
            'What is (a + b) squared?|a squared + 2ab + b squared|a squared + b squared|2a + 2b|ab squared',
            'Factorise 2x + 4|2(x + 2)|2(x + 4)|4(x + 2)|x(2 + 4)',
        ],
    ],
    [ // Class 8 Maths: Shapes and Data
        [
            'How many sides does a quadrilateral have?|4|3|5|6',
            'What is the sum of the angles of a quadrilateral?|360 degrees|180 degrees|90 degrees|270 degrees',
            'Which shape has 4 equal sides and 4 right angles?|Square|Triangle|Circle|Pentagon',
        ],
        [
            'What is the area of a 5 cm by 4 cm rectangle?|20 square cm|9 square cm|18 square cm|25 square cm',
            'What is the area of a square of side 6 cm?|36 square cm|24 square cm|12 square cm|66 square cm',
            'What is the formula for the area of a triangle?|Half of base times height|Base plus height|Base times base|Two times height',
        ],
        [
            'What is the volume of a cube of side 2 cm?|8 cubic cm|4 cubic cm|6 cubic cm|12 cubic cm',
            'What is the volume of a cuboid?|Length times width times height|Length plus width plus height|Length times width only|Four times length',
            'Which unit measures volume?|Cubic metre|Metre|Square metre|Kilogram',
        ],
        [
            'Which graph uses bars to compare values?|Bar graph|Paragraph|Map|Flag',
            'Which chart is a circle cut into slices?|Pie chart|Line graph|Table|Bar graph',
            'What does frequency mean?|How many times something occurs|The biggest value|The name of a chart|The total of all pages',
        ],
        [
            'What is the mean of 2, 4 and 6?|4|6|12|3',
            'What is the chance of getting heads on a fair coin?|1/2|1|1/4|0',
            'How many faces does a normal die have?|6|4|8|12',
        ],
    ],
    [ // Class 8 Science: Living World
        [
            'What is the basic unit of life?|Cell|Stone|Atom of iron|Water drop',
            'Which part controls the cell?|Nucleus|Cell wall|Vacuole|Cytoplasm',
            'Which is found in plant cells but not animal cells?|Cell wall|Nucleus|Cytoplasm|Cell membrane',
        ],
        [
            'Which tool helps us see tiny germs?|Microscope|Telescope|Thermometer|Ruler',
            'Which organism helps make curd?|Lactobacillus|Mosquito|Earthworm|Spider',
            'Which disease is caused by a virus?|Common cold|Fracture|Sunburn|Scurvy',
        ],
        [
            'What is sowing?|Putting seeds in the soil|Cutting ripe crops|Storing grain|Removing weeds',
            'What is harvesting?|Cutting and gathering ripe crops|Ploughing the field|Watering seeds|Adding manure',
            'What is irrigation?|Supplying water to crops|Selling crops|Drying grain|Killing insects',
        ],
        [
            'Which place protects wild animals?|Wildlife sanctuary|Shopping mall|Factory|Bus depot',
            'What does endangered mean?|At risk of disappearing|Very common|Newly born|Kept as a pet',
            'What helps protect forests?|Planting trees|Cutting all trees|Burning leaves|Dumping waste',
        ],
        [
            'Which animal lays eggs?|Hen|Cow|Dog|Cat',
            'Which animal gives birth to young ones?|Cow|Frog|Hen|Butterfly',
            'What does a young frog look like first?|Tadpole|Chick|Puppy|Calf',
        ],
    ],
    [ // Class 8 Science: Physics
        [
            'What is a force?|A push or a pull|A colour|A kind of food|A unit of time',
            'What is pressure?|Force acting on a unit area|Speed of a car|Weight of air only|Length of a rope',
            'Which cuts better?|A sharp knife|A blunt knife|A spoon|A round ball',
        ],
        [
            'What does friction do?|Opposes motion|Makes light|Creates water|Stops gravity',
            'Which surface has the least friction?|Smooth ice|Rough road|Sand|Grass',
            'What can reduce friction?|Oil|Sand|Glue|Rough cloth',
        ],
        [
            'How is sound produced?|By vibrations|By shadows|By mirrors|By magnets only',
            'Sound cannot travel through|Vacuum|Water|Air|Iron',
            'What unit measures frequency?|Hertz|Metre|Kilogram|Litre',
        ],
        [
            'What does a plane mirror do?|Reflects light|Makes sound|Stores heat|Produces electricity',
            'Which gives its own light?|Sun|Moon|Mirror|Table',
            'How many main colours are seen in a rainbow?|7|3|5|10',
        ],
        [
            'Which material conducts electricity?|Copper|Rubber|Dry wood|Plastic',
            'What gives power to a torch?|Cell|Lens|Switch cover|Glass',
            'What does a switch do?|Opens or closes a circuit|Makes water flow|Measures length|Cools the wire',
        ],
    ],
    [ // Class 8 Science: Chemistry
        [
            'How many common states of matter are solid, liquid and gas?|3|2|5|10',
            'Which is a liquid at room temperature?|Water|Iron|Oxygen|Wood',
            'Ice changing to water is called|Melting|Freezing|Boiling|Condensation',
        ],
        [
            'Which is a metal?|Iron|Sulphur|Oxygen|Carbon',
            'Which is a non-metal?|Oxygen|Copper|Gold|Silver',
            'What happens to iron left in moist air?|It rusts|It melts|It becomes gold|It disappears',
        ],
        [
            'Which gas is needed for burning?|Oxygen|Nitrogen|Helium|Carbon dioxide',
            'Which can put out a small fire?|Sand|Petrol|Paper|Kerosene',
            'What is a fuel?|A substance that burns to give heat|A type of mirror|A safety rule|A kind of soil',
        ],
        [
            'Coal is a|Fossil fuel|Renewable plant food|Metal|Gas cylinder',
            'Which comes from petroleum?|Diesel|Salt|Cotton|Milk',
            'Why should we save fossil fuels?|They take very long to form|They never run out|They grow in a day|They are only toys',
        ],
        [
            'What is the taste of lemon?|Sour|Sweet|Salty|Bitter',
            'Acid turns blue litmus|Red|Green|Black|White',
            'Base turns red litmus|Blue|Yellow|Pink|White',
        ],
    ],
    [ // Class 8 English: Grammar
        [
            'Which word is a noun?|School|Run|Quickly|Blue',
            'Which word is a pronoun?|She|Table|Jump|Happy',
            'Which is a proper noun?|Chennai|City|River|Boy',
        ],
        [
            'Which word is a verb?|Write|Book|Green|Slowly',
            'Choose the correct word: She ___ to school.|goes|go|going|gone',
            'Choose the correct word: They ___ playing.|are|is|am|be',
        ],
        [
            'What is the past tense of eat?|ate|eated|eating|eats',
            'Which sentence is in the future tense?|I will study|I studied|I study|I am studying',
            'What is the past tense of go?|went|goed|going|goes',
        ],
        [
            'Which word is an adjective?|Tall|Sing|Softly|They',
            'Which word is an adverb?|Quickly|Quick|House|Jump',
            'In the phrase red ball, what does red do?|Describes the ball|Names a person|Shows an action|Joins two sentences',
        ],
        [
            'What ends a question?|Question mark|Comma|Full stop|Colon',
            'What starts a sentence?|A capital letter|A comma|A small letter|A number sign',
            'What separates items in a list?|Comma|Question mark|Exclamation mark|Bracket',
        ],
    ],
    [ // Class 8 English: Words
        [
            'Which word means the same as happy?|Glad|Sad|Angry|Tired',
            'Which word means the same as big?|Large|Tiny|Thin|Short',
            'Which word means the same as begin?|Start|End|Stop|Close',
        ],
        [
            'What is the opposite of hot?|Cold|Warm|Bright|Dry',
            'What is the opposite of ancient?|Modern|Old|Large|Quiet',
            'What is the opposite of brave?|Cowardly|Strong|Bold|Kind',
        ],
        [
            'What is the opposite of kind using a prefix?|Unkind|Kindly|Kindness|Kinder',
            'What does the prefix re mean in rewrite?|Again|Not|Before|Under',
            'Which word has a suffix?|Careful|Care|Run|Sun',
        ],
        [
            'A person who writes books is an|Author|Actor|Pilot|Farmer',
            'A place where books are kept for reading is a|Library|Bakery|Garage|Bank',
            'A person who treats sick people is a|Doctor|Tailor|Painter|Driver',
        ],
        [
            'What does a piece of cake mean?|Very easy|Very sweet|Very costly|Very far',
            'What does once in a blue moon mean?|Very rarely|Every night|Very quickly|Very happily',
            'What does break the ice mean?|Start a friendly talk|Freeze water|Fight loudly|Go to sleep',
        ],
    ],
    [ // Class 8 English: Reading and Writing
        [
            'What is the main idea of a passage?|What it is mostly about|The first letter|The page number|The longest word',
            'What often shows the topic of a text?|The title|The margin|The ink colour|The page size',
            'What should you do with a new word?|Use nearby words to guess the meaning|Stop reading forever|Tear the page|Ignore the whole text',
        ],
        [
            'What is a paragraph?|Sentences about one idea|A single letter|A list of numbers|A book cover',
            'What does a topic sentence tell?|The main point of the paragraph|The author age|The price|The page number',
            'Which word shows an order of events?|Next|Blue|Happy|Table',
        ],
        [
            'How can a formal letter begin?|Dear Sir or Madam|Hey buddy|Yo|What is up',
            'Which is a polite closing?|Yours faithfully|See ya|Bye bye now|Whatever',
            'What should a letter to the principal be?|Clear and polite|Rude and long|Full of slang|Blank',
        ],
        [
            'What does a story need?|Characters and events|Only numbers|Only a title|A price list',
            'Where does the ending come?|At the last part|Before the title|At the very start|In the index',
            'Which is a good story opener?|One rainy morning|The end|Total marks|Page two',
        ],
        [
            'What should you do while others speak?|Listen carefully|Interrupt|Shout|Walk away',
            'How should you speak to a class?|Clearly|In a whisper|With your back turned|Very fast',
            'What helps before a speech?|Practice|Forgetting notes|Skipping sleep|Hiding',
        ],
    ],
    [ // Class 8 Social Science: History
        [
            'Which is a source of history?|Old coins|A new pencil|A blank page|A plastic spoon',
            'Who studies old remains by digging?|Archaeologist|Astronaut|Chef|Dentist',
            'Where are old objects kept for people to see?|Museum|Petrol bunk|Market|Cinema hall',
        ],
        [
            'Which company came from Britain to trade in India?|East India Company|Indian Railways|United Nations|Red Cross',
            'In which year was the Battle of Plassey?|1757|1857|1947|1600',
            'Who was the Nawab of Bengal at Plassey?|Siraj ud Daulah|Akbar|Ashoka|Tipu Sultan',
        ],
        [
            'Where did the sepoys rise in May 1857?|Meerut|Chennai|Goa|Shimla',
            'Which queen of Jhansi fought the British?|Rani Lakshmibai|Razia Sultana|Nur Jahan|Victoria',
            'Who was called the emperor during the revolt?|Bahadur Shah Zafar|Babur|Humayun|Harsha',
        ],
        [
            'Who led the Salt March?|Mahatma Gandhi|Lord Curzon|Akbar|Ashoka',
            'In which year did India become free?|1947|1930|1950|1857',
            'Who was the first Prime Minister of India?|Jawaharlal Nehru|Rajendra Prasad|Subhas Chandra Bose|Bhagat Singh',
        ],
        [
            'Who worked to end the practice of sati?|Raja Ram Mohan Roy|Robert Clive|Aurangzeb|Lord Dalhousie',
            'Who started a school for girls in Pune with her husband?|Savitribai Phule|Rani Lakshmibai|Sarojini Naidu|Mother Teresa',
            'Who was the chief architect of the Indian Constitution?|B R Ambedkar|C V Raman|R K Narayan|Homi Bhabha',
        ],
    ],
    [ // Class 8 Social Science: Geography
        [
            'Which is a natural resource?|Water|Plastic chair|Television|Bicycle',
            'Which is a renewable resource?|Sunlight|Coal|Petroleum|Natural gas',
            'What does conservation mean?|Using resources carefully|Wasting resources|Selling all land|Burning forests',
        ],
        [
            'What is the top layer of land where plants grow?|Soil|Lava|Cloud|Glacier',
            'What helps stop soil erosion?|Planting trees|Cutting trees|Overgrazing|Removing grass',
            'Which saves water?|Rainwater harvesting|Leaving taps open|Washing roads daily|Ignoring leaks',
        ],
        [
            'What is agriculture?|Growing crops and raising animals|Making cars|Printing books|Building roads',
            'Which crop needs a lot of water?|Rice|Bajra|Cactus|Date palm',
            'Which is a fibre crop?|Cotton|Wheat|Sugarcane|Mango',
        ],
        [
            'What do industries do?|Turn raw materials into goods|Make rain|Grow forests naturally|Count stars',
            'Which raw material is used to make steel?|Iron ore|Cotton|Milk|Rubber',
            'Which city is known for software industry?|Bengaluru|Ooty|Puri|Ajmer',
        ],
        [
            'What shows directions on a map?|Compass symbol|Price tag|Title font|Page fold',
            'What is the capital of Tamil Nadu?|Chennai|Madurai|Coimbatore|Salem',
            'Which ocean is south of India?|Indian Ocean|Arctic Ocean|Atlantic Ocean|Southern Ocean',
        ],
    ],
    [ // Class 8 Social Science: Civics
        [
            'What is the Constitution?|The basic set of rules of a country|A story book|A map of rivers|A school timetable',
            'When did the Indian Constitution come into effect?|26 January 1950|15 August 1947|2 October 1950|14 November 1949',
            'Which right lets us go to school?|Right to Education|Right to drive|Right to own a zoo|Right to skip rules',
        ],
        [
            'What are the two Houses of Parliament?|Lok Sabha and Rajya Sabha|Court and Police|Mayor and Collector|Bank and Post',
            'What is the minimum voting age in India?|18|16|21|25',
            'What does Parliament mainly do?|Makes laws|Grows crops|Runs trains only|Prints story books',
        ],
        [
            'Which is the highest court in India?|Supreme Court|District Court|High School|Village fair',
            'Who decides cases in a court?|Judge|Shopkeeper|Pilot|Gardener',
            'What should courts give?|Fair justice|Free toys|Weather reports|Movie tickets',
        ],
        [
            'What does equality mean?|Treating people fairly and equally|Helping only friends|Favouring the rich|Ignoring rules',
            'Which is an example of discrimination?|Not letting someone play because of caste|Sharing lunch with all|Taking turns|Helping a classmate',
            'How should we treat a new classmate?|With respect|With teasing|By ignoring|With anger',
        ],
        [
            'What is a village local body called?|Gram Panchayat|Parliament|High Court|Cabinet',
            'Which is a job of local government?|Keeping streets clean|Printing money|Declaring war|Launching rockets',
            'Who can help keep our area clean?|Everyone|Nobody|Only visitors|Only children abroad',
        ],
    ],
    [ // Class 8 Computer: Basics
        [
            'Which is an input device?|Keyboard|Monitor|Printer|Speaker',
            'Which is an output device?|Monitor|Mouse|Keyboard|Scanner',
            'What is called the brain of the computer?|CPU|Mouse|Cable|Screen guard',
        ],
        [
            'Which memory is cleared when power is off?|RAM|Hard disk|Pen drive|DVD',
            'Which can store files and be carried easily?|Pen drive|Keyboard|Monitor|Mouse',
            'Which is the biggest unit?|GB|KB|MB|Byte',
        ],
        [
            'Which is an operating system?|Windows|Keyboard|Paint brush|Router cable',
            'What does an operating system do?|Manages the computer|Cooks food|Charges the sun|Cuts paper',
            'Which is used to type a letter?|Word processor|Calculator|Music player|Camera',
        ],
        [
            'What is a box in a spreadsheet called?|Cell|Slide|Page|Pixel',
            'Which adds numbers in a spreadsheet?|SUM|PRINT|SAVE|OPEN',
            'A spreadsheet formula starts with|=|?|#|@',
        ],
        [
            'Each page of a presentation is called a|Slide|Cell|Row|Folder',
            'Which makes a slide easy to read?|Large clear text|Tiny text|Too many colours|Crowded pictures',
            'What should you do to keep your work?|Save the file|Close without saving|Unplug at once|Delete it',
        ],
    ],
    [ // Class 8 Computer: Internet Safety
        [
            'What is the internet?|A network of connected computers|A single keyboard|A printed book|A type of battery',
            'Which is a web browser?|Chrome|Excel sheet|Printer|Mouse pad',
            'What is used to find information online?|Search engine|Stapler|Scanner lid|Charger',
        ],
        [
            'Which is the strongest password?|T7#mango!Rain|123456|password|abcd',
            'Who can you share your password with?|A parent or guardian|A stranger|Everyone online|A pop-up message',
            'What should you do on a shared computer?|Log out after use|Stay logged in|Save your password|Leave the screen open',
        ],
        [
            'Which symbol is in an email address?|@|%|&|*',
            'What is spam?|Unwanted messages|A safe file|A computer part|A search result only',
            'An unknown email asks you to click a link. What should you do?|Do not click and tell an adult|Click quickly|Send your password|Forward it to friends',
        ],
        [
            'Someone is bullying you online. What should you do?|Tell a trusted adult|Keep it secret|Bully back|Share your address',
            'Which should stay private?|Your home address|Your favourite colour|A maths formula|The name of a planet',
            'Before sharing news online, you should|Check if it is true|Share it at once|Change the facts|Add rumours',
        ],
        [
            'What is a computer virus?|A harmful program|A human fever|A kind of mouse|A screen colour',
            'What helps protect a computer?|Antivirus software|Random downloads|Unknown pen drives|Turning off updates',
            'Where should you download apps from?|A trusted app store|Any pop-up|An unknown link|A spam email',
        ],
    ],
    [ // Class 8 Computer: Coding
        [
            'What is an algorithm?|Step by step instructions|A computer screen|A kind of wire|A password',
            'What is a flowchart?|A diagram of steps|A water pipe|A list of friends|A type of font',
            'Which shape shows a decision in a flowchart?|Diamond|Oval|Rectangle|Star',
        ],
        [
            'Which is a programming language?|Python|Printer|Pixel|Folder',
            'What is a bug?|An error in a program|A new keyboard|A saved file|A fast computer',
            'What is debugging?|Finding and fixing errors|Deleting the computer|Drawing insects|Buying software',
        ],
        [
            'What does a variable do?|Stores a value|Cleans the screen|Prints paper|Connects to power',
            'If x = 3 and y = 4, what is x + y?|7|34|12|1',
            'Which is a good variable name for a score?|score|2score|my score|score!',
        ],
        [
            'What does a loop do?|Repeats steps|Stops the computer|Deletes files|Changes the monitor',
            'A loop runs 5 times and prints Hi each time. How many Hi are printed?|5|1|4|10',
            'When is a loop useful?|When a task repeats|When nothing happens|To turn off power|To draw a cable',
        ],
        [
            'Which word is used to check a condition?|if|cat|run fast|page',
            'If marks are 35 or more, show Pass. What shows for 50?|Pass|Fail|Nothing|35',
            'A condition can be|True or false|Red or blue|Big or loud|Hot or sweet',
        ],
    ],
];
$multipleBank = [
    'maths' => ['Which 2 are even numbers?', '8', '7', '14', '9'],
    'science' => ['Which 2 are living things?', 'A neem tree', 'A stone', 'A parrot', 'A spoon'],
    'english' => ['Which 2 words are nouns?', 'Teacher', 'Quickly', 'Garden', 'Sing'],
    'social' => ['Which 2 are rivers of India?', 'Ganga', 'Thar', 'Kaveri', 'Himalaya'],
    'computer' => ['Which 2 are input devices?', 'Keyboard', 'Monitor', 'Mouse', 'Speaker'],
];
$puzzleSteps = [
    'maths' => ['Read the problem', 'Choose the method', 'Do the calculation', 'Check the answer'],
    'science' => ['Ask a question', 'Make a guess', 'Do the experiment', 'Write the result'],
    'english' => ['Choose a topic', 'Write a first draft', 'Correct the mistakes', 'Write the final copy'],
    'social' => ['Stone Age', 'Bronze Age', 'Iron Age', 'Computer Age'],
    'computer' => ['Understand the problem', 'Plan the steps', 'Write the code', 'Test the program'],
];

$videoId = null;
$videoUrl = 'assets/videos/demo-black-screen-10min.mp4';
$videoDurationSeconds = 600;
$videoCredit = 'This demo lesson uses a video to exercise progress and checkpoint behavior.';
$youtubeLessons = [
    'Class 8 Science: Living World' => [
        'Crop production' => [
            'id' => 'zSwZzC-7B5I',
            'url' => 'https://youtu.be/zSwZzC-7B5I?si=GhboGiarEOjEGM1k',
            'duration' => 376,
        ],
    ],
    'Class 8 English: Words' => [
        'Prefixes and suffixes' => [
            'id' => 'ROI30KN7Mig',
            'url' => 'https://www.youtube.com/live/ROI30KN7Mig?si=laWxAzsISMRT1jRW',
            'duration' => 239,
        ],
    ],
    'Class 8 English: Reading and Writing' => [
        'Letter writing' => [
            'id' => 'C7oebqj3PCY',
            'url' => 'https://youtu.be/C7oebqj3PCY?si=_z7CZ-1Fw7drJg-o',
            'duration' => 1022,
        ],
    ],
];
$youtubeVideosById = [];
foreach ($youtubeLessons as $lessons) {
    foreach ($lessons as $video) {
        if (!preg_match('/\A[A-Za-z0-9_-]{11}\z/', $video['id']) || $video['duration'] < 1) {
            throw new RuntimeException('A seeded YouTube video has invalid metadata.');
        }
        $youtubeVideosById[$video['id']] = $video;
    }
}
$questionTypes = [
    'text_options',
    'image_text_options',
    'image_options',
    'text_image_options',
    'hotspot',
    'puzzle',
    'draw',
];
$expectedCourseCount = 15;
$expectedLessonCount = 75;
$expectedQuestionCount = 375;

if (count($catalog) !== $expectedCourseCount) {
    fwrite(STDERR, "Demo catalog validation failed: expected 15 courses.\n");
    exit(1);
}

try {
    $images = demoImageAssets($root, !$dryRun);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->beginTransaction();

    foreach ($tables as $table) {
        $pdo->exec('DELETE FROM `' . str_replace('`', '``', (string)$table) . '`');
    }

    $permissionRows = [
        ['users.manage', 'Manage instructors and students'],
        ['instructors.approve', 'Approve instructor accounts'],
        ['courses.manage_all', 'Manage every course'],
        ['courses.manage_own', 'Manage own courses'],
        ['courses.approve', 'Approve and publish courses'],
        ['lessons.manage', 'Manage lessons'],
        ['questions.manage', 'Manage questions'],
        ['plans.manage', 'Manage subscription plans'],
        ['payments.view', 'View payments'],
        ['reports.view', 'View reports'],
        ['settings.manage', 'Change settings'],
    ];
    $roleIds = [];
    foreach ([['admin', 'Administrator'], ['instructor', 'Instructor'], ['student', 'Student']] as [$slug, $name]) {
        $roleIds[$slug] = demoInsert($pdo, 'roles', ['slug' => $slug, 'name' => $name]);
    }
    $permissionIds = [];
    foreach ($permissionRows as [$slug, $description]) {
        $permissionIds[$slug] = demoInsert($pdo, 'permissions', ['slug' => $slug, 'description' => $description]);
    }
    foreach ($permissionIds as $permissionId) {
        demoInsert($pdo, 'role_permissions', ['role_id' => $roleIds['admin'], 'permission_id' => $permissionId]);
    }
    foreach (['courses.manage_own', 'lessons.manage', 'questions.manage', 'reports.view'] as $slug) {
        demoInsert($pdo, 'role_permissions', [
            'role_id' => $roleIds['instructor'],
            'permission_id' => $permissionIds[$slug],
        ]);
    }

    foreach ($questionTypes as $slug) {
        $names = [
            'text_options' => 'Text with Options',
            'image_text_options' => 'Image with Text Options',
            'image_options' => 'Image Options',
            'text_image_options' => 'Text and Image Options',
            'hotspot' => 'Hotspot',
            'puzzle' => 'Puzzle',
            'draw' => 'Draw',
        ];
        demoInsert($pdo, 'question_types', ['slug' => $slug, 'name' => $names[$slug], 'is_active' => 1]);
    }
    $typeIds = [];
    foreach ($pdo->query('SELECT id, slug FROM question_types')->fetchAll() as $row) {
        $typeIds[$row['slug']] = (int)$row['id'];
    }
    if (array_diff($questionTypes, array_keys($typeIds))) {
        throw new RuntimeException('One or more registered question types could not be seeded.');
    }

    $categoryIds = [];
    $categoryNames = [
        'maths' => ['Maths', 'Numbers, algebra, shapes and data.'],
        'science' => ['Science', 'Living world, physics and chemistry.'],
        'english' => ['English', 'Grammar, words, reading and writing.'],
        'social' => ['Social Science', 'History, geography and civics.'],
        'computer' => ['Computer Science', 'Basics, internet safety and coding.'],
    ];
    foreach ($categoryNames as $slug => [$name, $description]) {
        $categoryIds[$slug] = demoInsert($pdo, 'course_categories', [
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'status' => 'active',
        ]);
    }
    $lessonCategoryIds = [];
    foreach ([['general', 'General'], ['tutorial', 'Tutorial']] as [$slug, $name]) {
        $lessonCategoryIds[$slug] = demoInsert($pdo, 'lesson_categories', [
            'name' => $name,
            'slug' => $slug,
            'status' => 'active',
        ]);
    }
    $questionCategoryId = demoInsert($pdo, 'question_categories', [
        'name' => 'Video Concept Check',
        'slug' => 'video-concept-check',
        'status' => 'active',
    ]);

    $planIds = [];
    foreach ([
        ['Basic', 'basic', 'Limited access for 30 days.', 499.00, 'monthly', 30, 'limited', 3, 0],
        ['Pro', 'pro', 'Unlimited course access for 30 days.', 999.00, 'monthly', 30, 'unlimited', null, 1],
        ['Annual Pro', 'annual-pro', 'Full course access for one year.', 9999.00, 'yearly', 365, 'unlimited', null, 0],
    ] as [$name, $slug, $description, $price, $period, $days, $access, $limit, $featured]) {
        $planIds[$slug] = demoInsert($pdo, 'subscription_plans', [
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'price' => $price,
            'billing_period' => $period,
            'duration_days' => $days,
            'course_access_type' => $access,
            'course_access_limit' => $limit,
            'allow_premium_courses' => 1,
            'allow_free_courses' => 1,
            'allow_downloads' => 0,
            'allow_certificates' => 1,
            'is_featured' => $featured,
            'status' => 'active',
        ]);
    }
    foreach ([
        ['basic', 'Up to 3 paid courses', 0],
        ['basic', 'Certificates included', 1],
        ['pro', 'Unlimited paid courses', 0],
        ['pro', 'Priority support', 1],
        ['annual-pro', 'Everything in Pro', 0],
        ['annual-pro', 'Best value yearly billing', 1],
    ] as [$slug, $feature, $order]) {
        demoInsert($pdo, 'subscription_features', [
            'plan_id' => $planIds[$slug],
            'feature_text' => $feature,
            'sort_order' => $order,
        ]);
    }
    foreach ([
        'site_name' => 'Video LMS',
        'currency' => 'INR',
        'instructor_courses_need_approval' => '1',
        'instructor_questions_need_approval' => '0',
        'instructor_lessons_need_approval' => '0',
        'allowed_video_providers' => 'youtube,vimeo,mp4',
        'allow_instructor_paid_courses' => '1',
        'contact_email' => 'support@example.com',
        'support_phone' => '',
    ] as $key => $value) {
        demoInsert($pdo, 'admin_settings', ['setting_key' => $key, 'setting_value' => $value]);
    }

    $accountSpecs = [
        ['email' => 'admin@demolms.test', 'role' => 'admin', 'first' => 'Demo', 'last' => 'Admin', 'phone' => null, 'qualification' => null, 'bio' => 'Demo administrator account.'],
        ['email' => 'instructor1@demolms.test', 'role' => 'instructor', 'first' => 'Asha', 'last' => 'Rao', 'phone' => '+91 9000000001', 'qualification' => 'M.Sc Mathematics, B.Ed', 'bio' => 'Class 8 school teacher.'],
        ['email' => 'instructor2@demolms.test', 'role' => 'instructor', 'first' => 'Vikram', 'last' => 'Nair', 'phone' => '+91 9000000002', 'qualification' => 'M.Sc Physics, B.Ed', 'bio' => 'Class 8 school teacher.'],
        ['email' => 'student1@demolms.test', 'role' => 'student', 'first' => 'Priya', 'last' => 'Sharma', 'phone' => '+91 9000000011', 'qualification' => null, 'bio' => 'Class 8 school student.'],
        ['email' => 'student2@demolms.test', 'role' => 'student', 'first' => 'Rahul', 'last' => 'Verma', 'phone' => '+91 9000000012', 'qualification' => null, 'bio' => 'Class 8 school student.'],
        ['email' => 'student3@demolms.test', 'role' => 'student', 'first' => 'Meera', 'last' => 'Patel', 'phone' => '+91 9000000013', 'qualification' => null, 'bio' => 'Class 8 school student.'],
    ];
    $passwordHash = password_hash('Demo@123', PASSWORD_DEFAULT);
    $userIds = [];
    foreach ($accountSpecs as $spec) {
        $roleId = $roleIds[$spec['role']];
        $approvedBy = $spec['role'] === 'admin' ? null : ($userIds['admin@demolms.test'] ?? null);
        $userIds[$spec['email']] = demoInsert($pdo, 'users', [
            'role_id' => $roleId,
            'email' => $spec['email'],
            'password_hash' => $passwordHash,
            'status' => 'active',
            'approval_status' => 'approved',
            'approved_by' => $approvedBy,
            'approved_at' => date('Y-m-d H:i:s'),
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);
        demoInsert($pdo, 'user_profiles', [
            'user_id' => $userIds[$spec['email']],
            'first_name' => $spec['first'],
            'last_name' => $spec['last'],
            'phone' => $spec['phone'],
            'qualification' => $spec['qualification'],
            'bio' => $spec['bio'],
        ]);
        demoInsert($pdo, 'notifications', [
            'user_id' => $userIds[$spec['email']],
            'type' => 'demo',
            'title' => 'Welcome to the Video LMS demo',
            'body' => 'Your demo account is ready to use.',
            'link' => null,
        ]);
    }
    $adminId = $userIds['admin@demolms.test'];
    $instructorIds = [
        $userIds['instructor1@demolms.test'],
        $userIds['instructor2@demolms.test'],
    ];
    $studentIds = [
        $userIds['student1@demolms.test'],
        $userIds['student2@demolms.test'],
        $userIds['student3@demolms.test'],
    ];
    foreach ($instructorIds as $instructorId) {
        foreach ($studentIds as $studentId) {
            demoInsert($pdo, 'instructor_students', [
                'instructor_id' => $instructorId,
                'student_id' => $studentId,
            ]);
        }
    }

    $now = date('Y-m-d H:i:s');
    $lessonSequence = [60, 150, 240, 330, 540];
    $courseIds = [];
    $courseLessonIds = [];
    $courseInstructorIds = [];
    $lessonDurations = [];
    $lessonSequences = [];
    $questionTypeTotals = array_fill_keys($questionTypes, 0);
    $lessonCount = 0;
    $questionCount = 0;
    $courseIndex = 0;
    foreach ($catalog as $courseSpec) {
        $courseIndex++;
        $instructorId = $instructorIds[$courseSpec['instructor'] - 1];
        $courseDescription = $courseDescriptions[$courseSpec['category']] . ' '
            . $videoCredit;
        $courseId = demoInsert($pdo, 'courses', [
            'instructor_id' => $instructorId,
            'category_id' => $categoryIds[$courseSpec['category']],
            'title' => $courseSpec['title'],
            'slug' => demoSlug($courseSpec['title']),
            'short_description' => $courseDescriptions[$courseSpec['category']],
            'description' => $courseDescription,
            'level' => 'beginner',
            'is_free' => $courseIndex % 5 === 1 ? 1 : 0,
            'price' => $courseIndex % 5 === 1 ? 0.00 : 1299.00 + ($courseIndex * 50),
            'discount_price' => $courseIndex % 5 === 1 ? null : 999.00 + ($courseIndex * 40),
            'duration_minutes' => 74,
            'language' => 'English',
            'is_featured' => $courseIndex <= 3 ? 1 : 0,
            'learning_outcomes' => implode('; ', $courseSpec['topics']),
            'seo_title' => $courseSpec['title'],
            'seo_description' => $courseDescriptions[$courseSpec['category']],
            'approval_status' => 'approved',
            'publish_status' => 'published',
            'published_at' => $now,
        ]);
        $courseIds[] = $courseId;
        $courseInstructorIds[] = $instructorId;
        demoInsert($pdo, 'course_category_relations', [
            'course_id' => $courseId,
            'category_id' => $categoryIds[$courseSpec['category']],
        ]);

        foreach ($courseSpec['topics'] as $lessonIndex => $topic) {
            $lessonCount++;
            $lessonTitle = $topic;
            $lessonSlug = demoSlug($courseSpec['title'] . '-' . ($lessonIndex + 1) . '-' . $topic);
            $categoryNote = $topicsByCategory[$courseSpec['category']][$lessonIndex % 3];
            $youtubeLesson = $youtubeLessons[$courseSpec['title']][$topic] ?? null;
            $lessonProvider = $youtubeLesson === null ? 'mp4' : 'youtube';
            $lessonVideoUrl = $youtubeLesson['url'] ?? $videoUrl;
            $lessonVideoId = $youtubeLesson['id'] ?? null;
            $lessonDuration = $youtubeLesson['duration'] ?? $videoDurationSeconds;
            $checkpointSequence = $youtubeLesson === null
                ? $lessonSequence
                : array_map(
                    static fn(int $timestamp): int => (int)round($timestamp * $lessonDuration / $videoDurationSeconds),
                    $lessonSequence
                );
            $lessonId = demoInsert($pdo, 'lessons', [
                'created_by' => $instructorId,
                'category_id' => $lessonCategoryIds[$lessonIndex % 2 === 0 ? 'tutorial' : 'general'],
                'title' => $lessonTitle,
                'slug' => $lessonSlug,
                'short_description' => 'Lesson: ' . $topic,
                'description' => 'Lesson: ' . $topic . ' | ' . $videoCredit,
                'video_provider' => $lessonProvider,
                'video_url' => $lessonVideoUrl,
                'video_external_id' => $lessonVideoId,
                'video_duration_seconds' => $lessonDuration,
                'level' => 'beginner',
                'learning_notes' => $categoryNote . ' Remember: ' . implode(' ', array_map(
                    static function (string $line): string {
                        $parts = explode('|', $line);
                        return $parts[0] . ' ' . $parts[1] . '.';
                    },
                    $questionBank[$courseIndex - 1][$lessonIndex]
                )),
                'min_watch_percent' => 90,
                'status' => 'published',
                'is_free_preview' => $lessonIndex === 0 ? 1 : 0,
            ]);
            demoInsert($pdo, 'course_lessons', [
                'course_id' => $courseId,
                'lesson_id' => $lessonId,
                'section_title' => $courseSpec['category'],
                'sort_order' => $lessonIndex + 1,
                'is_free_preview' => $lessonIndex === 0 ? 1 : 0,
                'is_required' => 1,
            ]);
            $courseLessonIds[$courseIndex - 1][] = $lessonId;
            $lessonDurations[$lessonId] = $lessonDuration;
            $lessonSequences[$lessonId] = $checkpointSequence;

            for ($questionIndex = 0; $questionIndex < 5; $questionIndex++) {
                $questionCount++;
                $typeSlug = $questionTypes[($courseIndex + $lessonIndex + $questionIndex - 1) % count($questionTypes)];
                $questionTypeTotals[$typeSlug]++;
                $correctIndex = ($courseIndex + $lessonIndex + $questionIndex) % 4;
                $multiple = $typeSlug === 'text_options' && $questionIndex === 0 && $lessonIndex % 2 === 0;
                $questionImage = null;
                $prompt = '';
                $answer = '';
                $wrongAnswers = [];
                $bankSlot = ['text_options' => 0, 'image_text_options' => 1, 'text_image_options' => 2][$typeSlug] ?? null;

                if ($multiple) {
                    [$prompt, $first, $wrongOne, $second, $wrongTwo] = $multipleBank[$courseSpec['category']];
                    $multipleTexts = [$first, $wrongOne, $second, $wrongTwo];
                    $answer = $first . ' and ' . $second . '.';
                } elseif ($bankSlot !== null) {
                    $parts = explode('|', $questionBank[$courseIndex - 1][$lessonIndex][$bankSlot]);
                    $prompt = $parts[0];
                    $answer = $parts[1];
                    $wrongAnswers = array_slice($parts, 2);
                    if ($typeSlug === 'image_text_options') {
                        $questionImage = $images['grid'];
                    }
                } elseif ($typeSlug === 'image_options') {
                    $prompt = $topic . ' - Fun picture check: which picture is yellow?';
                    $answer = 'The yellow picture.';
                    $wrongAnswers = ['', '', ''];
                } elseif ($typeSlug === 'hotspot') {
                    $questionImage = $images['grid'];
                    $prompt = $topic . ' - Fun picture check: click the yellow box.';
                    $answer = 'The yellow box is at the top right.';
                } elseif ($typeSlug === 'puzzle') {
                    $prompt = $courseSpec['title'] . ': put the 4 steps in order.';
                    $answer = implode(', then ', $puzzleSteps[$courseSpec['category']]) . '.';
                } elseif ($typeSlug === 'draw') {
                    $questionImage = $images['grid'];
                    $prompt = 'Draw a simple picture about: ' . $topic;
                    $answer = 'Your teacher will check your drawing.';
                }

                $questionId = demoInsert($pdo, 'questions', [
                    'created_by' => $instructorId,
                    'category_id' => $questionCategoryId,
                    'type_id' => $typeIds[$typeSlug],
                    // The question is saved as the title, with its category and lesson below.
                    'title' => $prompt,
                    'description' => $categoryNames[$courseSpec['category']][0] . ' | ' . $lessonTitle . ': ' . $prompt,
                    'difficulty' => 'low',
                    'image' => $questionImage,
                    'explanation' => $answer,
                    'learning_notes' => $categoryNote,
                    'hint' => 'Think about what you learned in this lesson.',
                    'success_message' => 'Great job!',
                    'failure_message' => 'Good try! Have another go.',
                    'allow_multiple_answers' => $multiple ? 1 : 0,
                    'status' => 'published',
                ]);
                if ($questionImage !== null) {
                    $purpose = $typeSlug === 'hotspot' ? 'hotspot_base' : ($typeSlug === 'draw' ? 'reference' : 'main');
                    demoInsert($pdo, 'question_media', [
                        'question_id' => $questionId,
                        'file_path' => $questionImage,
                        'mime_type' => 'image/png',
                        'purpose' => $purpose,
                    ]);
                }

                if (in_array($typeSlug, ['text_options', 'image_text_options', 'image_options', 'text_image_options'], true)) {
                    if ($multiple) {
                        $correctOptions = [0, 2];
                        $optionTexts = $multipleTexts;
                    } else {
                        $correctOptions = [$correctIndex];
                        $optionTexts = $wrongAnswers;
                        array_splice($optionTexts, $correctIndex, 0, [$answer]);
                    }
                    $imageKeys = ['blue', 'yellow', 'red', 'green'];
                    foreach ($optionTexts as $optionIndex => $optionText) {
                        $optionImage = null;
                        $storedText = $optionText;
                        if ($typeSlug === 'image_options' || $typeSlug === 'text_image_options') {
                            $imageKey = $typeSlug === 'image_options' ? $imageKeys[$optionIndex] : $imageKeys[($optionIndex + $correctIndex) % 4];
                            $optionImage = $images[$imageKey];
                            if ($typeSlug === 'image_options') {
                                $storedText = 'Picture ' . chr(65 + $optionIndex);
                            }
                            demoInsert($pdo, 'question_media', [
                                'question_id' => $questionId,
                                'file_path' => $optionImage,
                                'mime_type' => 'image/png',
                                'purpose' => 'option',
                            ]);
                        }
                        demoInsert($pdo, 'question_options', [
                            'question_id' => $questionId,
                            'option_text' => $storedText,
                            'option_image' => $optionImage,
                            'is_correct' => in_array($optionIndex, $correctOptions, true) ? 1 : 0,
                            'sort_order' => $optionIndex,
                        ]);
                    }
                    if ($typeSlug === 'image_options') {
                        $correctYellowPosition = array_search('yellow', $imageKeys, true);
                        $statement = $pdo->prepare(
                            'UPDATE question_options SET is_correct = (sort_order = ?) WHERE question_id = ?'
                        );
                        $statement->execute([$correctYellowPosition, $questionId]);
                    }
                } elseif ($typeSlug === 'hotspot') {
                    for ($spot = 0; $spot < 4; $spot++) {
                        demoInsert($pdo, 'question_hotspots', [
                            'question_id' => $questionId,
                            'label' => 'Box ' . ($spot + 1),
                            'shape' => 'rect',
                            'x' => $spot % 2 === 0 ? 6 : 55,
                            'y' => $spot < 2 ? 12 : 56,
                            'width' => 39,
                            'height' => 31,
                            'radius' => null,
                            'is_correct' => $spot === 1 ? 1 : 0,
                        ]);
                    }
                } elseif ($typeSlug === 'puzzle') {
                    foreach ($puzzleSteps[$courseSpec['category']] as $pieceIndex => $pieceText) {
                        demoInsert($pdo, 'question_puzzle_pieces', [
                            'question_id' => $questionId,
                            'piece_text' => $pieceText,
                            'piece_image' => null,
                            'correct_position' => $pieceIndex + 1,
                        ]);
                    }
                } elseif ($typeSlug === 'draw') {
                    demoInsert($pdo, 'question_answers', [
                        'question_id' => $questionId,
                        'answer_text' => '<!--canvas:800,500-->Check that the drawing is neat and fits the lesson topic.',
                        'requires_manual_review' => 1,
                    ]);
                }

                demoInsert($pdo, 'lesson_questions', [
                    'lesson_id' => $lessonId,
                    'question_id' => $questionId,
                    'timestamp_seconds' => $checkpointSequence[$questionIndex],
                    'display_mode' => $questionIndex % 3 === 0 ? 'popup' : ($questionIndex % 3 === 1 ? 'sidebar' : 'fullscreen'),
                    'is_mandatory' => 1,
                    'pause_video' => 1,
                    'resume_after_answer' => 1,
                    'show_explanation' => 1,
                    'show_learning_notes' => 1,
                    'allow_retry' => 1,
                    'max_attempts' => 0,
                    'correct_feedback' => 'Great job! ' . $answer,
                    'incorrect_feedback' => 'Good try! Read the lesson note and try again.',
                    'is_active' => 1,
                ]);
            }
        }
    }

    $enrollmentCount = 0;
    $certificateCount = 0;
    $reviewCount = 0;
    foreach ($studentIds as $studentIndex => $studentId) {
        foreach ($courseIds as $courseIndex => $courseId) {
            $daysAgo = ($courseIndex + $studentIndex) % 15;
            $enrolledAt = date('Y-m-d H:i:s', strtotime('-' . $daysAgo . ' days'));
            demoInsert($pdo, 'course_enrollments', [
                'student_id' => $studentId,
                'course_id' => $courseId,
                'source' => 'admin',
                'payment_id' => null,
                'assigned_by' => $adminId,
                'status' => 'active',
                'enrolled_at' => $enrolledAt,
            ]);
            $enrollmentCount++;

            if ($studentIndex === 0 && $courseIndex === 0) {
                $progressState = 'not_started';
                $completedLessons = 0;
            } elseif ($studentIndex === 0 && $courseIndex === 1) {
                $progressState = 'in_progress';
                $completedLessons = 0;
            } elseif (($studentIndex * 15 + $courseIndex) % 11 === 0) {
                $progressState = 'completed';
                $completedLessons = 5;
            } elseif (($studentIndex + $courseIndex) % 3 === 0) {
                $progressState = 'in_progress';
                $completedLessons = 1 + (($studentIndex + $courseIndex) % 2);
            } else {
                $progressState = 'not_started';
                $completedLessons = 0;
            }

            foreach ($courseLessonIds[$courseIndex] as $lessonIndex => $lessonId) {
                $lessonDuration = $lessonDurations[$lessonId];
                $firstCheckpoint = $lessonSequences[$lessonId][0];
                $lessonState = 'not_started';
                $watched = 0;
                $maxPermitted = 0;
                $lastPosition = 0;
                $spent = 0;
                $completedAt = null;
                if ($progressState === 'completed' || $lessonIndex < $completedLessons) {
                    $lessonState = 'completed';
                    $watched = $lessonDuration;
                    $maxPermitted = $lessonDuration;
                    $lastPosition = $lessonDuration;
                    $spent = $lessonDuration;
                    $completedAt = $enrolledAt;
                } elseif ($progressState === 'in_progress' && $lessonIndex === $completedLessons) {
                    $lessonState = 'in_progress';
                    $maxPermitted = $firstCheckpoint;
                }
                demoInsert($pdo, 'student_lesson_progress', [
                    'student_id' => $studentId,
                    'lesson_id' => $lessonId,
                    'last_position_seconds' => $lastPosition,
                    'max_permitted_seconds' => $maxPermitted,
                    'watched_seconds' => $watched,
                    'time_spent_seconds' => $spent,
                    'status' => $lessonState,
                    'completed_at' => $completedAt,
                ]);
            }

            demoInsert($pdo, 'student_course_progress', [
                'student_id' => $studentId,
                'course_id' => $courseId,
                'completed_lessons' => $completedLessons,
                'total_lessons' => 5,
                'progress_percent' => $completedLessons * 20,
                'status' => $progressState,
                'completed_at' => $progressState === 'completed' ? $enrolledAt : null,
            ]);
            $activity = $progressState === 'completed'
                ? 'course_completed'
                : ($progressState === 'in_progress' ? 'lesson_started' : 'enrolled');
            demoInsert($pdo, 'student_learning_activity', [
                'student_id' => $studentId,
                'course_id' => $courseId,
                'lesson_id' => $courseLessonIds[$courseIndex][min($completedLessons, 4)],
                'activity' => $activity,
                'seconds_spent' => $progressState === 'completed' ? $videoDurationSeconds : ($progressState === 'in_progress' ? 300 : 0),
                'created_at' => $enrolledAt,
            ]);

            if ($progressState === 'completed') {
                demoInsert($pdo, 'certificates', [
                    'certificate_no' => 'DEMO-S' . ($studentIndex + 1) . '-C' . str_pad((string)($courseIndex + 1), 2, '0', STR_PAD_LEFT) . '-' . date('Ymd'),
                    'student_id' => $studentId,
                    'course_id' => $courseId,
                    'file_path' => null,
                    'issued_at' => $enrolledAt,
                ]);
                $certificateCount++;
            }
            if (($studentIndex + $courseIndex) % 4 === 0) {
                demoInsert($pdo, 'course_reviews', [
                    'course_id' => $courseId,
                    'student_id' => $studentId,
                    'rating' => 4 + (($studentIndex + $courseIndex) % 2),
                    'review' => 'Fun and easy to understand.',
                    'status' => 'approved',
                    'created_at' => $enrolledAt,
                ]);
                $reviewCount++;
            }
        }
    }

    $actualCourses = (int)demoValue($pdo, 'SELECT COUNT(*) FROM courses');
    $actualLessons = (int)demoValue($pdo, 'SELECT COUNT(*) FROM lessons');
    $actualQuestions = (int)demoValue($pdo, 'SELECT COUNT(*) FROM questions');
    $actualTimelineRows = (int)demoValue($pdo, 'SELECT COUNT(*) FROM lesson_questions');
    $lessonsWithoutFiveQuestions = (int)demoValue(
        $pdo,
        'SELECT COUNT(*) FROM lessons l LEFT JOIN lesson_questions lq ON lq.lesson_id = l.id
         GROUP BY l.id HAVING COUNT(lq.id) <> 5'
    );
    $maxTimestamp = (int)demoValue($pdo, 'SELECT MAX(timestamp_seconds) FROM lesson_questions');
    $wrongVideos = 0;
    $actualYoutubeIds = [];
    foreach ($pdo->query('SELECT video_provider,video_url,video_external_id,video_duration_seconds FROM lessons')->fetchAll() as $lessonVideo) {
        if ($lessonVideo['video_provider'] === 'youtube') {
            $id = (string)$lessonVideo['video_external_id'];
            $expectedVideo = $youtubeVideosById[$id] ?? null;
            if (
                $expectedVideo === null
                || $lessonVideo['video_url'] !== $expectedVideo['url']
                || (int)$lessonVideo['video_duration_seconds'] !== $expectedVideo['duration']
            ) {
                $wrongVideos++;
                continue;
            }
            $actualYoutubeIds[] = $id;
        } elseif (
            $lessonVideo['video_provider'] !== 'mp4'
            || $lessonVideo['video_url'] !== $videoUrl
            || $lessonVideo['video_external_id'] !== null
            || (int)$lessonVideo['video_duration_seconds'] !== $videoDurationSeconds
        ) {
            $wrongVideos++;
        }
    }
    sort($actualYoutubeIds);
    $expectedYoutubeIds = array_keys($youtubeVideosById);
    sort($expectedYoutubeIds);
    if ($actualYoutubeIds !== $expectedYoutubeIds) {
        $wrongVideos++;
    }
    $checkpointsPastVideoEnd = (int)demoValue(
        $pdo,
        'SELECT COUNT(*) FROM lesson_questions lq
         JOIN lessons l ON l.id=lq.lesson_id
         WHERE lq.timestamp_seconds >= l.video_duration_seconds'
    );
    $wrongCheckpointSchedules = 0;
    foreach ($lessonSequences as $lessonId => $expectedSequence) {
        $actualSequence = array_map(
            'intval',
            $pdo->query('SELECT timestamp_seconds FROM lesson_questions WHERE lesson_id=' . (int)$lessonId . ' ORDER BY timestamp_seconds')->fetchAll(PDO::FETCH_COLUMN)
        );
        if ($actualSequence !== $expectedSequence) {
            $wrongCheckpointSchedules++;
        }
    }
    $accountCount = (int)demoValue($pdo, 'SELECT COUNT(*) FROM users');
    $passwordHashes = $pdo->query(
        'SELECT password_hash FROM users WHERE email IN (
            "admin@demolms.test", "instructor1@demolms.test", "instructor2@demolms.test",
            "student1@demolms.test", "student2@demolms.test", "student3@demolms.test"
        )'
    )->fetchAll(PDO::FETCH_COLUMN);
    $verifiedPasswordCount = 0;
    foreach ($passwordHashes as $storedHash) {
        if (password_verify('Demo@123', (string)$storedHash)) {
            $verifiedPasswordCount++;
        }
    }
    if ($lessonsWithoutFiveQuestions > 0) {
        throw new RuntimeException('Every seeded lesson must have exactly five timestamped questions.');
    }
    if (
        $actualCourses !== $expectedCourseCount
        || $actualLessons !== $expectedLessonCount
        || $actualQuestions !== $expectedQuestionCount
        || $actualTimelineRows !== $expectedQuestionCount
        || $checkpointsPastVideoEnd !== 0
        || $wrongCheckpointSchedules !== 0
        || $wrongVideos !== 0
        || $accountCount !== 6
        || $verifiedPasswordCount !== 6
        || in_array(0, $questionTypeTotals, true)
    ) {
        throw new RuntimeException('Seed verification failed; expected course, lesson, question, video, account, or type totals did not match.');
    }

    if ($dryRun) {
        $pdo->rollBack();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        echo "Dry run passed. No database rows or upload files were changed.\n";
    } else {
        $pdo->commit();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        echo "Demo reset and import completed for database video_lms.\n";
    }
    echo "Courses: {$actualCourses}; lessons: {$actualLessons}; questions: {$actualQuestions}; "
        . "enrollments: {$enrollmentCount}; certificates: {$certificateCount}; reviews: {$reviewCount}.\n";
    echo "Question types: " . implode(', ', array_map(
        static fn(string $slug, int $count): string => $slug . '=' . $count,
        array_keys($questionTypeTotals),
        array_values($questionTypeTotals)
    )) . ".\n";
    echo "All demo passwords: Demo@123. 72 lessons use the 10:00 MP4 and 3 use YouTube; latest checkpoint: {$maxTimestamp} seconds.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    } catch (Throwable $restoreError) {
        fwrite(STDERR, "Also failed to restore foreign-key checks: {$restoreError->getMessage()}\n");
    }
    fwrite(STDERR, "Demo import failed and the database transaction was rolled back: {$e->getMessage()}\n");
    exit(1);
}