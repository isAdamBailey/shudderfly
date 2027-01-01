<?php

namespace App\Support;

use App\Http\Controllers\BookController;
use App\Http\Controllers\GameController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Book;
use App\Models\Category;
use App\Models\Collage;
use App\Models\MovieFavorite;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\Song;
use App\Models\Sound;
use App\Support\Collage as CollageLayout;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The Games World scene registry: every place in the world (the road, and
 * later the rooms of a house) and the interactables in it. See issue #130.
 *
 * definitions() is the raw registry, with games by slug only, so tests can
 * validate it. scenes() is what the page receives: each `game` interactable
 * given its name and its confirm card from GameController::games(), so
 * nothing about a game is written down twice.
 */
final class GamesWorld
{
    /** The two sides of the road a road interactable can stand on. */
    public const ROAD_SIDES = ['far', 'near'];

    /** Library category doors along each of a landing's long walls, the
     * back and the front. */
    public const LIBRARY_DOORS_PER_WALL = 4;

    /** Library category rooms per landing: a wall of doors on the back,
     * and another on the front. */
    public const LIBRARY_ROOMS_PER_FLOOR = 2 * self::LIBRARY_DOORS_PER_WALL;

    /** A category room's shelves: rows of books, how far apart along their
     * wall (world units), and where they start (past the door). */
    public const LIBRARY_SHELF_ROWS = 3;

    public const LIBRARY_BOOK_SPAN = 110;

    public const LIBRARY_SHELVES_FROM = 260;

    /** The longest a category room's shelf runs along the back wall
     * (world units): a longer one goes half there and half round on the
     * front wall, so the room is half as long. */
    public const LIBRARY_WALL_SHELF = self::ROOM_FRAME;

    /** The most books a shelf in the Library's hall holds (its Popular,
     * Forgotten and seasonal shelves): three columns, within one page of
     * books.category. */
    public const LIBRARY_HALL_SHELF = 9;

    /** The most movies the hall's movie rack holds (the Movies dialog's
     * favourites, newest first): as many columns as fit along
     * LIBRARY_WALL_SHELF. */
    public const LIBRARY_MOVIE_SHELF = 8 * self::LIBRARY_SHELF_ROWS;

    /** The Library hall's movie podium (moviePodium()): opens the Movies
     * dialog, and where a shared movie's link stands you. */
    public const MOVIE_PODIUM = 'movie-podium';

    /** How tall the movie podium stands: well over the Butt, as an old
     * library's lectern would. */
    public const MOVIE_PODIUM_SIZE = 250;

    /** The collage hung as a masterpiece right of the hall's movie rack
     * (collageArt()): its bottom `y` up the wall, `w` × `h`, a collage's
     * 8.5 × 11 page nearly as tall as the wall (ROOM_FRAME / 2) and
     * centred up it, ornate frame and all. */
    public const COLLAGE_ART = ['y' => 40, 'w' => 286, 'h' => 370];

    /** How much of a room's width the camera shows at once, the same in
     * every room so everything in the world is drawn at one size (walls are
     * half this tall). A wider room scrolls as the Butt walks; a narrower
     * one doesn't fill the view. room() sets it. */
    public const ROOM_FRAME = 900;

    /** The most lamps (point lights) a room may have: each one costs every
     * lit material in it. Every room has at least one, so night isn't dark. */
    public const ROOM_LIGHTS_MAX = 4;

    /** A Library room's reading lamps: about one for this much shelf, up
     * to ROOM_LIGHTS_MAX, hung this high and this far out from the wall. A
     * ceiling light hangs further out, over the middle of the floor. */
    private const LIBRARY_LAMP_SPACING = 600;

    private const LIBRARY_LAMP_Y = 440;

    private const LIBRARY_LAMP_Z = 140;

    private const LIBRARY_CEILING_Z = 250;

    /** How many of the family's videos a TV flicks between, picked once a
     * day (pickedToday()). */
    public const TV_CHANNELS = 6;

    /**
     * The site setting that lets logged-in people in the world see each
     * other (issue #174). Off, the page joins no presence channel and the
     * channels refuse anyone who tries; whoever already joined stays until
     * they leave the page.
     */
    public const TOGETHER_SETTING = 'world_together_enabled';

    /** How many songs a radio turns through, picked once a day
     * (pickedToday()). */
    public const RADIO_STATIONS = 6;

    /** An entertainment center's size in world units (scenes/
     * entertainmentCenter.js draws it): `w` along the wall, `h` to its top,
     * where a radio stands, `d` deep: its knobs stay clear of where the
     * Butt walks (useRoom.js MARGIN). */
    public const ENTERTAINMENT_CENTER = ['w' => 380, 'h' => 120, 'd' => 36];

    /** A kitchen counter (scenes/kitchenCounter.js draws it): `h` to its
     * worktop, where things stand on it, `d` deep, clear of where the Butt
     * walks (useRoom.js MARGIN). Its wall cabinets hang from `y` up the
     * wall, `h` tall and `d` deep, under the season's decorations. */
    public const KITCHEN_COUNTER = ['h' => 92, 'd' => 44];

    public const KITCHEN_CABINETS = ['y' => 200, 'h' => 90, 'd' => 34];

    /** The Cockroach's fireplace (scenes/fireplace.js draws it), its size in
     * world units: `w` along the wall, `h` to its mantel, where Hank's
     * portrait stands, `d` deep. */
    public const FIREPLACE = ['w' => 440, 'h' => 200, 'd' => 50];

    /** Where the fire burns in that fireplace: `y` up off the hearth, `z`
     * out from the wall. */
    private const HEARTH_FIRE = ['y' => 6, 'z' => 20];

    /** The most sounds of his own a cast member toots (castSounds()): each
     * one loads on the visitor's first tap in the world. */
    public const CAST_SOUNDS_MAX = 8;

    /** The slug of Hank's book: the Cockroach's House hangs his photos. */
    public const HANK_BOOK = 'hank';

    /** What Guster's House searches the family's pages for: his photos
     * hang on his wall. */
    public const GUSTER_SEARCH = 'guster';

    /** What the Garage searches the family's pages for: photos of garages
     * hang on its walls. */
    public const GARAGE_SEARCH = 'garage';

    /** Guster's hello, a recording on the Sounds page ("guster hello"): its
     * S3 key, his toot when he's tapped (the puff with it). Only production has
     * the file: elsewhere his toot falls back to the fart. */
    public const GUSTER_HELLO = 'sounds/d81e2f70-318a-44f3-b967-c48d1c91ce0f.m4a';

    /** The Farts & Sounds Exhibit's sound buttons, on every wall: [emoji,
     * wall, along it] (onWall()), switches, buttons and things that honk.
     * Each plays one of the Sounds page's recordings (exhibitSounds()), so
     * this many are picked a day. */
    private const EXHIBIT_BUTTONS = [
        ['🔴', 'back', 120], ['🎚️', 'back', 240], ['🔘', 'back', 360], ['🎛️', 'back', 540], ['🕹️', 'back', 660], ['🛎️', 'back', 780],
        ['📯', 'right', 110], ['🪠', 'right', 225], ['☎️', 'right', 340],
        ['📟', 'front', 150], ['🎺', 'front', 270], ['🪗', 'front', 630], ['🔔', 'front', 750],
        ['🧯', 'left', 110], ['🎷', 'left', 225], ['🪀', 'left', 340],
    ];

    /** The exhibit's fart memorabilia, by key (`toys.exhibit_<key>`, each
     * reading its placard aloud): [emoji, wall, along it]. */
    private const EXHIBITS = [
        'jar' => ['🫙', 'back', 180],
        'trophy' => ['🏆', 'back', 450],
        'beans' => ['🫘', 'back', 720],
        'skunk' => ['🦨', 'right', 225],
        'cheese' => ['🧀', 'front', 180],
        'cushion' => ['🎈', 'front', 720],
        'statue' => ['🗿', 'left', 225],
    ];

    /** How far out from the back wall a spiral staircase's middle stands. */
    private const STAIRS_FROM_BACK = 220;

    /** How high up the wall the Cockroach's candle sconces hang. */
    private const SCONCE_Y = 270;

    /** The auditorium's stage (scenes/stage.js draws it and its curtain):
     * `h` up off the floor, where its instruments stand, and `d` out from
     * the back wall, the whole of which it runs along. The Butt keeps off
     * it (useRoom.js) and plays them from in front. */
    public const STAGE = ['h' => 30, 'd' => 180];

    /** The Garage's door (three/garageDoor.js draws it), in the middle of
     * its back wall: `w` across and `h` up, under the season's
     * decorations, in hinged `sections` that roll up and back under the
     * ceiling. The opener hangs from the ceiling past the end of the
     * track, the room's `light` lamp hung under it by the room
     * (RoomScene.js), wherever this says. */
    public const GARAGE_DOOR = ['w' => 560, 'h' => 300, 'sections' => 4, 'light' => 'opener'];

    /** Where the Garage stands on the road (issue #230): the middle of its
     * door, the right of the Butt's House as you face it, as the Garage is
     * off his hall. RoadScene.js joins its wing onto the house however
     * wide the house is drawn, and the Library is far enough along to
     * leave it room on the tallest stage. */
    public const GARAGE_ON_ROAD = 740;

    /** Where the billboard of games stands on the road: with room between
     * the Garage and the Library on the tallest stage (a Vitest test checks
     * it). */
    public const BILLBOARD_ON_ROAD = 1150;

    /** Where a spotlight (three/spotlight.js) hangs from the curtain's
     * valance: `y` its foot, `size` tall, `z` just out in front of the
     * curtain, and the stage floor it shines at, `aim` out from the back
     * wall. */
    private const SPOTLIGHT = ['y' => 330, 'size' => 56, 'z' => self::STAGE['d'] + 14, 'aim' => 70];

    /** How far apart the auditorium's chairs stand along a row. */
    private const SEAT_PITCH = 58;

    /** The walls of a room things can go on (onWall()). `back` is the far
     * wall, as you come in, and `front` the one across from it, behind you
     * (hidden while you face the back); `left` and `right` are the ends. */
    public const ROOM_WALLS = ['back', 'left', 'right', 'front'];

    /** A room's looks, by name: `walls.back` (and `walls.sides`, and
     * `walls.front`, which is like the sides unless it says) from WALLS,
     * `walls.floor` from FLOORS. three/roomLooks.js draws each one (a Vitest
     * test keeps the lists in step). */
    public const WALLS = ['wallpaper-stripes', 'wallpaper-dots', 'wallpaper-green', 'tiles', 'brick', 'plaster', 'stone', 'curio'];

    public const FLOORS = ['wood', 'lino', 'tiles', 'carpet', 'moss', 'concrete', 'flagstones'];

    /** Front doors a building on the road may have instead of the plain
     * wooden one (a road door's `door`): scenes/streetGeometry.js DOORS (a
     * Vitest test keeps them in step). */
    public const DOORS = ['guster'];

    /** Looks a room's door may have instead of the 🚪 card, each a hint at
     * what's through it (a room door's `look`): three/roomDoor.js
     * ROOM_DOORS (a Vitest test keeps them in step). */
    public const ROOM_DOORS = ['outside', 'bedroom', 'bathroom', 'kitchen', 'garage', 'music'];

    /** Named building shapes a road door's (or the billboard's) `facade` may
     * give, instead of the street's plain gabled house: streetGeometry.js
     * FACADES (a Vitest test keeps them in step). */
    public const FACADES = ['beans', 'billboard', 'butt', 'gothic', 'haunted'];

    /** Named sounds a toy's `sound` may use: sounds.js (a Vitest test keeps
     * them in step). */
    public const SOUNDS = ['hiss', 'tick', 'bell', 'chomp', 'bonk', 'whoosh', 'pop', 'thud', 'fanfare', 'gulp', 'pour', 'burp'];

    /** The minigames a `minigame` interactable may start:
     * World/minigames/index.js (a Vitest test keeps them in step). */
    public const MINIGAMES = ['toot-catch', 'toot-slots', 'butts-not-working', 'water-in-the-stomach', 'sick-in-bed'];

    /** Clock faces a hall clock may wear: three/clockFaces.js (a Vitest test
     * keeps them in step). */
    public const CLOCKS = ['round', 'school', 'octagon', 'cuckoo', 'sunburst', 'arch', 'hex', 'banjo'];

    /** A pipe organ's keyboard zones, deepest first: each is a button of
     * its own, named `toys.organ_<zone>` (scenes/organLayout.js draws as
     * many). */
    public const ORGAN_ZONES = ['deep', 'low', 'high', 'squeaky'];

    /** Props modelled in 3D that an interactable's `model` may name:
     * three/models.js (a Vitest test keeps them in step). */
    public const MODELS = ['radio', 'table-lamp', 'slot-machine', 'fridge', 'oven', 'microwave', 'washing-machine', 'grandfather-clock', 'armchair', 'spotlight', 'toilet', 'bathtub', 'toilet-roll', 'sound-altar', 'exhibit-entry', 'movie-podium', 'pegboard', 'garage-button', 'toolbox', 'urinal', 'bed'];

    /** What a model that stands on the floor takes up, per unit of its
     * size: `w` across and `d` out from the wall, three/footprints.js's (a
     * Vitest test keeps them in step), so a room's layout can be checked
     * here. */
    public const MODEL_FOOTPRINTS = [
        'fridge' => ['w' => 0.48, 'd' => 0.18],
        'oven' => ['w' => 1.09, 'd' => 0.4],
        'microwave' => ['w' => 1.5, 'd' => 0.48],
        'washing-machine' => ['w' => 0.7, 'd' => 0.36],
        'grandfather-clock' => ['w' => 0.3, 'd' => 0.14],
        'armchair' => ['w' => 0.8, 'd' => 0.3],
        'toilet' => ['w' => 0.62, 'd' => 0.48],
        'bathtub' => ['w' => 1.35, 'd' => 1.0],
        'toilet-roll' => ['w' => 0.45, 'd' => 0.23],
        'sound-altar' => ['w' => 0.95, 'd' => 0.58],
        'exhibit-entry' => ['w' => 0.96, 'd' => 0.2],
        'movie-podium' => ['w' => 0.55, 'd' => 0.35],
        'pegboard' => ['w' => 1.6, 'd' => 0.06],
        'garage-button' => ['w' => 0.62, 'd' => 0.12],
        'toolbox' => ['w' => 1.5, 'd' => 0.75],
        'urinal' => ['w' => 0.42, 'd' => 0.36],
        'bed' => ['w' => 1, 'd' => 1.5],
    ];

    /** Frames a wall picture or a room's photo can hang in (its
     * `image.frame`), drawn by three/pictureFrame.js; with none it hangs on
     * a plain panel. Each by how far its moulding reaches past the picture
     * (its `border` there; a Vitest test keeps them in step), so leave
     * that much room. */
    public const PICTURE_FRAMES = ['ornate' => 18, 'green' => 14];

    /** The moves a toy may play: CAST_MOVES in characters.js (a Vitest test
     * keeps them in step). A prop can play any; a cast member only its own. */
    public const MOVES = [
        'idle', 'excited', 'hop', 'walk', 'wiggle', 'toot', 'thrown', 'eat',
        'bounce', 'flush', 'gulp', 'scuttle', 'hiss', 'wobble', 'chomp',
    ];

    /** An interactable's fields that are lang keys in definitions() and
     * visible text in scenes() (games are named by GameController::games()),
     * as is a scene's `label`. A field may take `<field>Args` to fill it in. */
    public const TRANSLATED = ['label', 'line', 'score'];

    /** Ids of the cast registry, CAST in resources/js/constants/characters.js
     * (a Vitest test keeps the two in step). Scenes name characters by these
     * ids, never by emoji. */
    public const CAST = [
        'butt', 'guster', 'toilet', 'cockroach', 'pizza', 'face',
        'blueberries', 'grapes', 'strawberry', 'taco', 'apple', 'sprout',
    ];

    /**
     * The raw registry. Visible text is a lang key here (`label`); scenes()
     * translates it. A `door` leads `to` a scene and puts the Butt at
     * `toSpot`, the id of an interactable there (the door back, usually).
     * Every room has one door marked `exit`: its way out, which Escape takes
     * when there's no way back to retrace (a reload, a shared link).
     *
     * Every game in GameController::games() is placed exactly once, on the
     * road or in a room.
     */
    public static function definitions(): array
    {
        // The Butt's hall, folded onto its four walls (issue #183): the
        // front door in the middle of the back wall, where you come in,
        // the bedroom off the left wall, the bathroom off the right, and
        // the kitchen on the front wall, beside the radio. A little wider than the frame, so the long walls scroll
        // a little; no deeper than before, so the back wall is no smaller.
        $hall = ['w' => 1300, 'd' => 500];
        $entry = intdiv($hall['w'], 2);
        // Where the radio stands on its entertainment center, along the
        // front wall as you face it, and the table lamp beside it.
        $den = 800;
        $tableLamp = $den - 120;
        $on = fn (string $wall, array $thing) => self::onWall($wall, $hall, $thing);
        // Guster's hall: no wider than the frame now his photos and slot
        // machine hang round the walls.
        $gusterHall = ['w' => self::ROOM_FRAME, 'd' => 450];
        // The Butt's bathroom, its toolbox against the right wall.
        $bathroom = ['w' => 760, 'd' => 450];
        $gusterOn = fn (string $wall, array $thing) => self::onWall($wall, $gusterHall, $thing);
        // His Farts & Sounds Exhibit, off the living room: as big.
        $exhibit = $gusterHall;
        // The Cockroach's Nest, folded onto its walls (issue #183): its
        // fireplace on the back wall, and its candles, where each burns
        // ([wall, x along it], up it at SCONCE_Y): one by the hearth, one
        // between the grandfather clock and the armchair on the right
        // wall, one by the auditorium's door on the front wall.
        $nest = ['w' => 1400, 'd' => 480];
        $nestOn = fn (string $wall, array $thing) => self::onWall($wall, $nest, $thing);
        $hearth = 840;
        $sconces = ['sconce-left' => ['back', 560], 'sconce-right' => ['right', 230], 'sconce-front' => ['front', 460]];
        // Its auditorium: the stage across the back wall, the house lit by
        // a candle on each end wall over the chairs, and the stage by two
        // spotlights hung from the curtain's valance, each at x, over the
        // instruments.
        $music = ['w' => self::ROOM_FRAME, 'd' => 480];
        $musicSconces = ['sconce-left' => ['left', 160], 'sconce-right' => ['right', 320]];
        $spotlights = ['spotlight-left' => 250, 'spotlight-right' => 680];
        // The kitchen, on its walls: the back is the cooking run, from the
        // door, the fridge, a counter, the oven, and a counter to the far
        // wall, with cabinets over both and the lamp over the oven. The
        // left wall has a counter with the microwave on it. Things on a
        // counter stand on its worktop, halfway back.
        $kitchen = ['w' => 900, 'd' => 500];
        $onKitchen = fn (string $wall, array $thing) => self::onWall($wall, $kitchen, $thing);
        $fridge = 264;
        $oven = 560;
        $worktop = ['y' => self::KITCHEN_COUNTER['h'], 'z' => intdiv(self::KITCHEN_COUNTER['d'], 2)];
        // The garage (issue #227): its door across the back wall, where
        // you come in facing, the way back to the hall behind you.
        $garage = ['w' => self::ROOM_FRAME, 'd' => 500];
        $onGarage = fn (string $wall, array $thing) => self::onWall($wall, $garage, $thing);

        return [
            'road' => [
                'kind' => 'road',
                'label' => 'messages.games.world.places.street',
                'interactables' => [
                    // The buildings you can go into, all on the far side,
                    // 600 apart but for the Butt's Garage beside his house:
                    // the Butt's own house first, by where it
                    // starts. His is the seat of a giant pair of pants, his
                    // cheeks the roof.
                    self::roadDoor('house', 400, 'far', '🏠', 'house', 'house.hall', facade: 'butt'),
                    // A great old gothic library, its sign in the rose window.
                    // The Garage (issue #230), joined onto the house: in
                    // only while its door's open (interactions/garageDoor.js),
                    // which you can only do from inside.
                    [
                        'id' => 'house-garage',
                        'type' => 'garage_door',
                        'x' => self::GARAGE_ON_ROAD,
                        'side' => 'far',
                        'emoji' => '🚗',
                        'label' => 'messages.games.world.places.house_garage',
                        'to' => 'house.garage',
                        'toSpot' => 'garage-opening',
                        'attachedTo' => 'house',
                        'line' => 'messages.games.world.garage.shut_outside',
                    ],
                    self::roadDoor('library', 1700, 'far', '📚', 'library', 'library.hall', facade: 'gothic'),
                    // A giant can of magic beans, because that's how Guster
                    // was born: pixie dust swirling round it, and Guster
                    // himself the sign over his green door.
                    self::roadDoor('guster-house', 2300, 'far', null, 'guster_house', 'guster-house.hall', cast: 'guster', door: 'guster', facade: 'beans'),
                    // A big scary house, its clock tower the hall's
                    // grandfather clock, the sign over its door.
                    self::roadDoor('cockroach-house', 2900, 'far', '🪳', 'cockroach_house', 'cockroach-house.hall', facade: 'haunted'),
                    // Every game in the world, listed on a billboard
                    // between the Garage and the Library: scenes() fills
                    // in its `games` (gameList()), so nothing to keep up
                    // here. Each leads straight to its game.
                    [
                        'id' => 'billboard',
                        'type' => 'billboard',
                        'x' => self::BILLBOARD_ON_ROAD,
                        'side' => 'far',
                        'emoji' => '🎮',
                        'label' => 'messages.games.world.billboard.title',
                        'facade' => 'billboard',
                    ],
                ],
            ],

            // --- The Butt's House ---------------------------------------------
            'house.hall' => self::room('house_hall', [
                // Floor size in world units: x across, z from the back wall
                // to the front wall.
                'size' => $hall,
                'spawn' => ['x' => $entry, 'z' => 330],
                'walls' => ['back' => 'wallpaper-stripes', 'floor' => 'wood'],
                // Against the front wall, with the radio on it.
                'entertainment' => [$on('front', self::entertainmentCenter($den))],
                // A lamp you can switch, and the table lamp by the radio
                // (its light hangs in its shade).
                'lights' => [
                    ['id' => 'lamp', 'x' => $entry + 300, 'z' => 240, 'y' => 200, 'color' => '#fbbf24', 'intensity' => 1.4],
                    // Hung in the lamp's shade by the room (RoomScene.js), wherever this says.
                    $on('front', ['id' => 'table-lamp', 'x' => $tableLamp, 'z' => 16, 'y' => 190, 'color' => '#ffd58a', 'intensity' => 1.1]),
                ],
            ], [
                // A door on every wall, each facing into the hall: the way
                // out on the back, the bedroom and bathroom at the ends,
                // the kitchen on the front.
                // Each looks like where it goes (ROOM_DOORS).
                self::roomDoor('front-door', $entry, 'road', 'house', exit: true, look: 'outside'),
                self::roomDoor('bedroom-door', 300, 'house.bedroom', 'hall-door', 'house_bedroom', wall: 'left', size: $hall, look: 'bedroom'),
                self::roomDoor('bathroom-door', 200, 'house.bathroom', 'hall-door', 'house_bathroom', wall: 'right', size: $hall, look: 'bathroom'),
                self::roomDoor('kitchen-door', 200, 'house.kitchen', 'hall-door', 'house_kitchen', wall: 'front', size: $hall, look: 'kitchen'),
                // The garage, beside the front door, between the first two clocks.
                self::roomDoor('garage-door', 310, 'house.garage', 'hall-door', 'house_garage', look: 'garage'),
                // A toy plays `move`, toots as `toot` (a cast id), says `line`
                // and switches `light`, whichever it has. `y` lifts one off the
                // floor (onto a wall).
                self::toy('doorbell', $entry + 160, 0, '🔔', 'doorbell', ['y' => 120, 'size' => 50, 'move' => 'wiggle', 'toot' => 'butt', 'line' => true]),
                // Clocks round the walls, each a different shape: four on
                // the back, either side of the front door, one by each end
                // door, and two on the front, either side of the radio.
                // Every other one chimes, the others tick.
                self::clock(1, 200, 'school', 'tick', 250),
                self::clock(2, 420, 'banjo', 'bell', 280),
                self::clock(3, 960, 'hex', 'tick', 240),
                self::clock(4, 1140, 'cuckoo', 'bell', 270),
                $on('left', self::clock(5, 110, 'round', 'tick', 250)),
                $on('right', self::clock(6, 390, 'sunburst', 'bell', 280)),
                $on('front', self::clock(7, 430, 'octagon', 'tick', 240)),
                $on('front', self::clock(8, 1120, 'arch', 'bell', 270)),
                $on('front', self::radio('radio', $den, 16, self::ENTERTAINMENT_CENTER['h'], 120)),
                $on('front', self::toy('table-lamp', $tableLamp, 16, null, 'table_lamp', ['y' => self::ENTERTAINMENT_CENTER['h'], 'size' => 110, 'model' => 'table-lamp', 'move' => 'wiggle', 'light' => 'table-lamp'])),
                self::toy('lamp-switch', $entry + 300, 240, '💡', 'lamp', ['move' => 'bounce', 'light' => 'lamp']),
                self::resident('strawberry', $entry - 220, 280, ['move' => 'hop', 'toot' => 'strawberry']),
            ]),

            'house.kitchen' => self::room('house_kitchen', [
                'size' => $kitchen,
                'spawn' => ['x' => 450, 'z' => 330],
                'walls' => ['back' => 'tiles', 'sides' => 'wallpaper-dots', 'floor' => 'lino'],
                'counters' => [
                    self::kitchenCounter(320, 500),
                    self::kitchenCounter(620, 900),
                    $onKitchen('left', self::kitchenCounter(150, 390)),
                ],
                'lights' => [self::lamp('lamp', $oven, 240, 0)],
            ], [
                self::roomDoor('hall-door', 120, 'house.hall', 'kitchen-door', 'house_hall', exit: true),
                self::lampSwitch($oven, 240),
                // The kitchen's games are its appliances, untitled: the
                // snacks in the fridge, the pizza in the oven, the sprouts
                // in the microwave. Their cards still show the burger, the
                // Pizza and the sprout. The fridge and the oven are as wide
                // and deep as their models (three/footprints.js: the oven
                // 1.09 of its size across, its cooktop at 0.84, the worktop),
                // and a thrown fruit can land on either. The microwave sits
                // on the left counter, shallow enough to stay on the worktop.
                self::game('toot-foods', $fridge, 0, ['size' => 230, 'emoji' => '🍔', 'model' => 'fridge', 'titled' => false]),
                self::game('costco-pizza-poop', $oven, 0, ['size' => 110, 'cast' => 'pizza', 'model' => 'oven', 'titled' => false]),
                $onKitchen('left', self::game('sprout-pox', 270, 2, ['y' => $worktop['y'], 'size' => 70, 'emoji' => '🥬', 'model' => 'microwave', 'titled' => false])),
                self::toy('sprout-pot', 410, $worktop['z'], '🍲', 'sprout_pot', ['y' => $worktop['y'], 'size' => 70, 'move' => 'wobble', 'toot' => 'sprout', 'line' => true]),
                // The fruit bowl, along the far counter: each toots at its
                // own pitch, and can be picked up and thrown about the room
                // (useThrowables.js), as the road's foods can.
                ...array_map(
                    fn ($fruit, $x) => self::resident($fruit, $x, $worktop['z'], ['y' => $worktop['y'], 'size' => 55, 'move' => 'hop', 'toot' => $fruit, 'throwable' => true]),
                    ['grapes', 'apple', 'blueberries'],
                    [690, 770, 845],
                ),
            ]),
            // The Garage: press the button on the right wall and its door
            // rolls up (or down, or stops) on the back wall, showing the
            // driveway out past it, the way out onto the road while it's
            // all the way up (issue #230). The opener
            // hangs from the ceiling past the end of the door's track, its
            // light lit by the opener, not a switch (`nightfall: false`), and shown
            // on the button too, and on the clicker that stays on screen
            // while you're here (Room3D.vue). Tools hang on the pegboard,
            // and photos of garages (pages that mention one), a new set each
            // day, on the front and right walls.
            'house.garage' => self::room('house_garage', [
                'size' => $garage,
                'spawn' => ['x' => 620, 'z' => 330],
                'walls' => ['back' => 'plaster', 'sides' => 'brick', 'floor' => 'concrete'],
                'photos' => array_map(
                    fn ($at) => $onGarage($at[1], self::photoFrame($at[0], $at[2], 150, 130, 100, ['search' => self::GARAGE_SEARCH], 'ornate')),
                    [['garage-1', 'front', 620], ['garage-2', 'front', 800], ['garage-3', 'right', 360]],
                ),
                'garageDoor' => ['x' => intdiv($garage['w'], 2), ...self::GARAGE_DOOR],
                'lights' => [
                    self::lamp('lamp', intdiv($garage['w'], 2), 420, 230),
                    // The opener's, lit by it, not a switch or nightfall.
                    [
                        ...self::lamp(self::GARAGE_DOOR['light'], intdiv($garage['w'], 2), self::GARAGE_DOOR['h'], self::GARAGE_DOOR['h']),
                        'color' => '#fff4d6',
                        'intensity' => 1,
                        'nightfall' => false,
                    ],
                ],
            ], [
                [
                    ...self::roomDoor('hall-door', 250, 'house.hall', 'garage-door', 'house_hall', exit: true, wall: 'front', size: $garage),
                    'arriveFacing' => 'back',
                ],
                $onGarage('front', self::toy('light-switch', 420, 0, '💡', 'light_switch', ['y' => 120, 'size' => 50, 'move' => 'wiggle', 'light' => ['lamp']])),
                $onGarage('right', [
                    ...self::toy('garage-button', 170, 0, null, 'garage_button', ['y' => 110, 'size' => 60, 'model' => 'garage-button', 'light' => ['opener']]),
                    'type' => 'garage_button',
                ]),
                // Through the door, while it's open, out to the road in front
                // of the Garage; shut, the Butt bumps into it. Built into the
                // room (the door itself is `garageDoor`), its button covers
                // the opening.
                [
                    'id' => 'garage-opening',
                    'type' => 'garage_door',
                    'x' => intdiv($garage['w'], 2),
                    'z' => 0,
                    'wall' => 'back',
                    'opening' => ['w' => self::GARAGE_DOOR['w'], 'h' => self::GARAGE_DOOR['h']],
                    'label' => 'messages.games.world.doors.outside',
                    'to' => 'road',
                    'toSpot' => 'house-garage',
                    'line' => 'messages.games.world.garage.shut',
                    // Coming in off the road, you face the door you came
                    // through, the Butt in front of it (a door's own wall).
                ],
                $onGarage('left', self::toy('pegboard', 250, 0, null, 'pegboard', ['y' => 130, 'size' => 120, 'model' => 'pegboard', 'move' => 'wiggle'])),
            ]),
            'house.bathroom' => self::room('house_bathroom', [
                // A compact footprint gives the fixtures room to breathe
                // without making the bathroom feel like a hallway.
                'size' => $bathroom,
                // Start in the open aisle between the bath and the toilet and
                // urinal, clear of them so he doesn't hide them.
                'spawn' => ['x' => 330, 'z' => 200],
                'walls' => ['back' => 'tiles', 'front' => 'tiles', 'floor' => 'tiles'],
                'lights' => [self::lamp('lamp', 240, 280, 0)],
            ], [
                self::roomDoor('hall-door', 120, 'house.hall', 'bathroom-door', 'house_hall', exit: true),
                self::lampSwitch(240, 280),
                self::toy('toilet-roll', 570, 0, null, 'toilet_roll', ['y' => 80, 'size' => 32, 'model' => 'toilet-roll']),
                self::game('boom', 660, 40, ['size' => 150, 'cast' => 'toilet', 'model' => 'toilet', 'titled' => false, 'blocksMovement' => true]),
                self::toy('plunger', 560, 80, '🪠', 'plunger', ['move' => 'bounce', 'line' => true]),
                // Keep the bath on a side wall: it remains visible while
                // facing the toilet, with a wide aisle between the fixtures.
                self::toy('bathtub', 0, 260, null, 'bathtub', ['size' => 200, 'model' => 'bathtub', 'wall' => 'left']),
                // The plumber's toolbox, left on the floor by the right wall:
                // the poop is stuck, and the Butt needs fixing.
                self::onWall('right', $bathroom, self::minigame('butts-not-working', 300, 20, '🧰', ['size' => 70, 'model' => 'toolbox', 'titled' => false])),
                // The urinal on the back wall beside the toilet, as in a
                // real bathroom: Drinks in the Stomach.
                self::minigame('water-in-the-stomach', 515, 0, '🚽', ['size' => 170, 'model' => 'urinal', 'titled' => false, 'blocksMovement' => true]),
            ]),
            'house.bedroom' => self::room('house_bedroom', [
                'size' => ['w' => 900, 'd' => 500],
                'spawn' => ['x' => 450, 'z' => 330],
                'walls' => ['back' => 'wallpaper-dots', 'sides' => 'plaster', 'floor' => 'carpet'],
                // A nightlight you can switch.
                'lights' => [
                    ['id' => 'nightlight', 'x' => 820, 'z' => 30, 'y' => 80, 'color' => '#a5b4fc', 'intensity' => 1.2],
                ],
            ], [
                self::roomDoor('hall-door', 110, 'house.hall', 'bedroom-door', 'house_hall', exit: true),
                self::tv('tv', 300, 230),
                // Someone is poorly in the bed: feed them till they smile. There's
                // no losing and no points, so it ends on words of its own.
                self::minigame('sick-in-bed', 630, 0, '🛏️', ['size' => 150, 'model' => 'bed', 'titled' => false, 'blocksMovement' => true, 'score' => null]),
                self::toy('nightlight', 820, 0, '🌙', 'nightlight', ['y' => 60, 'size' => 50, 'move' => 'wiggle', 'light' => 'nightlight']),
            ]),

            // --- The Library: a floor of rooms per few book categories ------------
            ...self::library(),

            // --- Guster's House: all in his greens -------------------------------
            // The way in on the back wall, by his washing machine with a
            // photo of him over it, and another past his lamp; his slot
            // machine on the right wall, the door to his Exhibit on the left,
            // and more photos of him (pages that mention him), a new set each
            // day, on the front wall. Guster stands in the room,
            // toward the slot machine, where he's seen from three walls.
            'guster-house.hall' => self::room('guster_house_hall', [
                'size' => $gusterHall,
                'spawn' => ['x' => 350, 'z' => 300],
                'walls' => ['back' => 'wallpaper-green', 'floor' => 'moss'],
                'photos' => array_map(
                    fn ($at) => $gusterOn($at[1], self::photoFrame($at[0], $at[2], 160, 100, 130, ['search' => self::GUSTER_SEARCH], 'green')),
                    [['guster-1', 'back', 180], ['guster-2', 'back', 760], ['guster-3', 'front', 330], ['guster-4', 'front', 570]],
                ),
                // A second, unseen lamp toward the front lights the side
                // and front walls and their photos: the bulb by the door is
                // the switch for both.
                'lights' => [self::lamp('lamp', 650, 280, 0), self::lamp('front-lamp', 450, 340, 330)],
            ], [
                self::roomDoor('front-door', 450, 'road', 'guster-house', exit: true),
                [
                    ...self::roomDoor('exhibit-door', 225, 'guster-house.exhibit', 'hall-door', 'guster_house_exhibit', wall: 'left', size: $gusterHall),
                    'model' => 'exhibit-entry',
                ],
                self::lampSwitch(650, 280, ['lamp', 'front-lamp']),
                self::resident('guster', 700, 240, ['size' => 150, 'move' => 'bounce', 'toot' => 'guster', 'clip' => self::GUSTER_HELLO]),
                // Guster's game is his washing machine, untitled like the
                // kitchen's appliances: catch the falling foods. As wide
                // and deep as its model (three/footprints.js: 0.7 of its
                // size across), and a thrown thing can land on it.
                self::minigame('toot-catch', 180, 0, '🧺', ['size' => 140, 'model' => 'washing-machine', 'titled' => false]),
                // His slot machine, in his greens with a toot cloud on top,
                // hung on the right wall: three Gusters wins.
                $gusterOn('right', self::minigame('toot-slots', 225, 0, '🎰', ['y' => 90, 'size' => 130, 'model' => 'slot-machine'])),
            ]),

            // Guster's Farts & Sounds Exhibit, a peculiarium off his living
            // room: every wall a panel of buttons and switches, each playing
            // one of the family's recordings from the Sounds page, a new set
            // each day, hung among his fart memorabilia on display, each
            // reading its placard. You come in through the front wall facing
            // the back.
            'guster-house.exhibit' => self::room('guster_house_exhibit', [
                'size' => $exhibit,
                'spawn' => ['x' => 450, 'z' => 300],
                'walls' => ['back' => 'curio', 'sides' => 'curio', 'floor' => 'wood'],
                'lights' => [self::lamp('lamp', 450, 330, 120), self::lamp('front-lamp', 450, 330, 330)],
            ], [
                [
                    ...self::roomDoor('hall-door', 450, 'guster-house.hall', 'exhibit-door', 'guster_house_hall', exit: true, wall: 'front', size: $exhibit),
                    'arriveFacing' => 'back',
                ],
                self::onWall('front', $exhibit, self::lampSwitch(570, 200, ['lamp', 'front-lamp'])),
                ...self::soundButtons($exhibit),
                ...(self::settingOn('sounds_enabled') ? [
                    self::toy('sound-altar', intdiv($exhibit['w'] * 2, 3), 225, null, 'sound_altar', [
                        'type' => 'sound_altar', 'model' => 'sound-altar', 'size' => 130,
                    ]),
                ] : []),
                ...array_map(
                    fn ($key, $at) => self::onWall($at[1], $exhibit, self::toy("exhibit-{$key}", $at[2], 0, $at[0], "exhibit_{$key}", ['y' => 230, 'size' => 70, 'move' => 'wobble', 'line' => true])),
                    array_keys(self::EXHIBITS),
                    self::EXHIBITS,
                ),
            ]),

            // --- The Cockroach's House: the Nest, and an auditorium off it.
            // Cockroach Fight and Cockroach Fart are the Nest's grandfather
            // clock and armchair, on its right wall.
            // Little cockroaches crawl the walls, the same picture as the
            // site header. Dark-ages stone, its lamps all flames: a fire in
            // the hearth under Hank's portrait on the back wall, and
            // candles in sconces. Every flame flickers. Photos of Hank from
            // his book hang either side of the fireplace, past the door's
            // EXIT sign and past the scroll, a new pair each day. The
            // auditorium's door is on the front wall, at its left end as you face
            // it: at the right end, across from the way in, the music tab
            // covered it on a phone.
            'cockroach-house.hall' => self::room('cockroach_house_hall', [
                'size' => $nest,
                'spawn' => ['x' => 280, 'z' => 320],
                'walls' => ['back' => 'stone', 'sides' => 'stone', 'floor' => 'flagstones'],
                'crawlers' => true,
                'fireplaces' => [['x' => $hearth, ...self::FIREPLACE]],
                'photos' => [
                    self::photoFrame('hank-left', 400, 150, 110, 150, ['book' => self::HANK_BOOK], 'ornate'),
                    self::photoFrame('hank-right', 1270, 150, 110, 150, ['book' => self::HANK_BOOK], 'ornate'),
                ],
                'lights' => [
                    self::flame('fire', $hearth, self::HEARTH_FIRE['y'], self::HEARTH_FIRE['z'], '#f97316', 1.3),
                    ...self::sconceFlames($sconces, $nest),
                ],
            ], [
                self::roomDoor('front-door', 160, 'road', 'cockroach-house', exit: true),
                self::roomDoor('music-door', 300, 'cockroach-house.music', 'nest-door', 'cockroach_house_music', wall: 'front', size: $nest, look: 'music'),
                // Hank, remembered over the fire, and on a scroll beside it
                // that reads itself aloud.
                self::picture('portrait', $hearth, self::FIREPLACE['h'], '/img/cockroach.png', 372, 200, 'cockroach_portrait'),
                self::toy('tribute', $hearth + 295, 0, '📜', 'tribute', ['y' => 110, 'size' => 70, 'move' => 'wiggle', 'line' => true]),
                self::toy('fire', $hearth, self::HEARTH_FIRE['z'], '🔥', 'fire', ['y' => self::HEARTH_FIRE['y'], 'size' => 96, 'move' => 'wiggle', 'light' => 'fire']),
                // Its games are its furniture, untitled like the kitchen's
                // appliances, their cards still showing the Cockroach. Each
                // is as wide as its model (MODEL_FOOTPRINTS) and shallow
                // enough that the Butt never walks into it.
                $nestOn('right', self::game('cockroach-fight', 120, 0, ['size' => 300, 'cast' => 'cockroach', 'model' => 'grandfather-clock', 'titled' => false])),
                $nestOn('right', self::game('cockroach', 350, 0, ['size' => 150, 'cast' => 'cockroach', 'model' => 'armchair', 'titled' => false])),
                ...self::sconceToys($sconces, $nest),
            ]),
            // The auditorium: the harp, the pipe organ and the bass drum
            // stand on the stage, left to right, behind a curtain that draws
            // shut across it and open again. Two rows of chairs face it
            // either side of an aisle, and the way back to the Nest is in
            // the front wall, past the end of the rows: you come in facing
            // the stage.
            'cockroach-house.music' => self::room('cockroach_house_music', [
                'size' => $music,
                'spawn' => ['x' => 450, 'z' => 340],
                'walls' => ['back' => 'stone', 'sides' => 'stone', 'floor' => 'flagstones'],
                'crawlers' => true,
                'stage' => ['w' => $music['w'], ...self::STAGE],
                'seats' => [self::seatRow(300, 196, 428), self::seatRow(300, 472, 704), self::seatRow(400, 196, 428), self::seatRow(400, 472, 704)],
                'lights' => [
                    ...self::sconceFlames($musicSconces, $music),
                    ...array_map(fn ($id, $x) => self::spotlight($id, $x), array_keys($spotlights), $spotlights),
                ],
            ], [
                [
                    ...self::roomDoor('nest-door', 780, 'cockroach-house.hall', 'music-door', 'cockroach_house_hall', exit: true, wall: 'front', size: $music),
                    'arriveFacing' => 'back',
                ],
                self::onStage(self::harp('harp', 180, 30), 'curtain'),
                self::onStage(self::organ('organ', 465), 'curtain'),
                self::onStage(self::drum('bass-drum', 750, 40), 'curtain'),
                self::curtain('curtain', $music['w']),
                ...array_map(
                    fn ($id, $x) => self::toy($id, $x, self::SPOTLIGHT['z'], null, 'spotlight', ['y' => self::SPOTLIGHT['y'], 'size' => self::SPOTLIGHT['size'], 'model' => 'spotlight', 'move' => 'wiggle', 'light' => $id, 'against' => 'back']),
                    array_keys($spotlights),
                    $spotlights,
                ),
                ...self::sconceToys($musicSconces, $music),
            ]),
        ];
    }

    /**
     * The Library, built from the book categories so a new one gets a room
     * with no code change. The ground floor (`library.hall`) is off the
     * street; stairs climb to landings (`library.floor-2`, …) with a door
     * each to a few category rooms (`library.category-<id>`, by id so a
     * rename keeps saved places and links). A category room is as long as
     * its shelves: LIBRARY_SHELF_ROWS rows of books, LIBRARY_BOOK_SPAN apart,
     * from LIBRARY_SHELVES_FROM along the back wall, and past
     * LIBRARY_WALL_SHELF round on the front (categoryShelves()).
     */
    private static function library(): array
    {
        $floors = Category::query()
            ->select(['id', 'name'])
            ->withCount('books')
            ->orderBy('name')
            ->get()
            ->chunk(self::LIBRARY_ROOMS_PER_FLOOR)
            ->values();
        // The ground floor is the first; landing $i is floor $i + 2.
        $floorId = fn (int $i) => $i < 0 ? 'library.hall' : 'library.floor-'.($i + 2);

        $roomW = self::ROOM_FRAME;
        // A landing: a stairwell's width at each end, and a door's width
        // apart for each category door between them, on the back wall and
        // again on the front.
        $stairsEnd = 150;
        $doorGap = 240;
        $landingW = 2 * $stairsEnd + self::LIBRARY_DOORS_PER_WALL * $doorGap;
        // Every Library room is as deep.
        $libraryD = 450;
        $landingSize = ['w' => $landingW, 'd' => $libraryD];

        // The hall: the front door at the left end, then the special
        // shelves, then the stairs up at the right; across from them, on
        // the front wall, the rack of favourite movies, the movie podium
        // right of it, away from the stairs, and right of that the month's
        // collage in a gilt frame.
        $shelves = self::hallShelves();
        $movies = self::movieShelf();
        $allShelves = array_values(array_filter([...$shelves, $movies]));
        // The podium stands 60 past the rack (or where it would start),
        // and the collage hangs centred between the podium and the wall's
        // end, at least 80 clear of each.
        $rackEnd = $movies ? self::shelfEnd($movies) : self::LIBRARY_SHELVES_FROM;
        $podiumW = (int) ceil(self::MOVIE_PODIUM_SIZE * self::MODEL_FOOTPRINTS['movie-podium']['w']);
        $podiumX = $rackEnd + 60 + intdiv($podiumW, 2);
        $podiumEnd = $podiumX + intdiv($podiumW, 2);
        $artW = self::COLLAGE_ART['w'] + 2 * self::PICTURE_FRAMES['ornate'];
        $hallW = max(
            $roomW,
            (int) (collect($allShelves)->max(fn ($shelf) => self::shelfEnd($shelf)) ?? 0) + 220,
            $podiumEnd + $artW + 160,
        );
        $artX = intdiv($podiumEnd + $hallW, 2);
        $hallSize = ['w' => $hallW, 'd' => $libraryD];
        $hallLights = [
            self::ceilingLamp($hallW),
            ...($shelves ? self::readingLamps($shelves[0]['x'], self::shelfEnd(end($shelves)), self::ROOM_LIGHTS_MAX - 2) : []),
            ...self::readingLamps($movies['x'] ?? $podiumX - intdiv($podiumW, 2), $artX + intdiv($artW, 2), 1, 'front', $hallSize),
        ];
        $scenes = [
            'library.hall' => self::room('library_hall', [
                'size' => $hallSize,
                'spawn' => ['x' => 300, 'z' => 300],
                'walls' => ['back' => 'brick', 'sides' => 'plaster', 'floor' => 'wood'],
                'lights' => $hallLights,
                ...($allShelves ? ['shelves' => $allShelves] : []),
            ], [
                self::roomDoor('front-door', 110, 'road', 'library', exit: true),
                self::lightSwitch(220, $hallLights),
                ...($floors->isEmpty() ? [] : [self::stairs(true, $floorId(0), $hallSize)]),
                self::onWall('front', $hallSize, self::moviePodium($podiumX)),
                self::onWall('front', $hallSize, self::collageArt($artX)),
            ]),
        ];

        // A pair of wall lamps high between a wall's outer doors: on the
        // back wall, and on the front once it has doors.
        $wallLamps = fn (string $wall) => array_map(
            fn ($side, $x) => self::onWall($wall, $landingSize, self::lamp("{$wall}-{$side}", $x, 390, 20, '💡')),
            ['left', 'right'],
            [$stairsEnd + $doorGap, $landingW - $stairsEnd - $doorGap],
        );

        foreach ($floors as $i => $categories) {
            $landing = $floorId($i);
            $floor = ['number' => $i + 2];
            $landingLights = [
                ...$wallLamps('back'),
                ...($categories->count() > self::LIBRARY_DOORS_PER_WALL ? $wallLamps('front') : []),
            ];
            $scenes[$landing] = [
                ...self::room('library_floor', [
                    'size' => $landingSize,
                    'spawn' => ['x' => $landingW / 2, 'z' => 300],
                    'walls' => ['back' => 'wallpaper-stripes', 'sides' => 'plaster', 'floor' => 'carpet'],
                    'lights' => $landingLights,
                ], [
                    // Down the way you came on the left, up on the right.
                    self::stairs(false, $floorId($i - 1), $landingSize),
                    self::lightSwitch(intdiv($landingW, 2), $landingLights),
                    // The first wall of categories along the back, the rest
                    // along the front, each left to right as you face it.
                    ...$categories->values()->map(fn ($category, $n) => [
                        ...self::roomDoor(
                            "category-{$category->id}",
                            $stairsEnd + intdiv($doorGap, 2) + ($n % self::LIBRARY_DOORS_PER_WALL) * $doorGap,
                            "library.category-{$category->id}",
                            'landing-door',
                            key: 'messages.games.world.doors.library_category',
                            wall: ['back', 'front'][intdiv($n, self::LIBRARY_DOORS_PER_WALL)],
                            size: $landingSize,
                        ),
                        // The Library's rooms open onto each other: a wide
                        // doorway, not a door (doorway.js), its category's
                        // name on a board over it (doorSign.js).
                        'open' => true,
                        'labelArgs' => self::categoryName($category),
                    ])->all(),
                    ...($i < $floors->count() - 1 ? [self::stairs(true, $floorId($i + 1), $landingSize)] : []),
                ]),
                'labelArgs' => $floor,
            ];

            foreach ($categories as $category) {
                $shelves = self::categoryShelves($category->name, $category->books_count);
                // Past the shelves, room for a second doorway back out.
                $width = max($roomW, self::shelfEnd($shelves[0]) + 270);
                $size = ['w' => $width, 'd' => $libraryD];
                // Reading lamps along the shelves, shared between their
                // walls; an emptied category's bare room has a ceiling light.
                $lights = $category->books_count > 0
                    ? collect($shelves)->flatMap(fn ($shelf) => self::readingLamps(
                        $shelf['x'],
                        self::shelfEnd($shelf),
                        intdiv(self::ROOM_LIGHTS_MAX, count($shelves)),
                        $shelf['wall'] ?? 'back',
                        $size,
                    ))->all()
                    : [self::ceilingLamp($width)];
                $scenes["library.category-{$category->id}"] = [
                    ...self::room('library_category', [
                        'size' => $size,
                        'spawn' => ['x' => 300, 'z' => 300],
                        'walls' => ['back' => 'wallpaper-dots', 'sides' => 'plaster', 'floor' => 'wood'],
                        'lights' => $lights,
                        // An emptied category (its books cleaned up) is a bare room.
                        ...($category->books_count > 0 ? ['shelves' => $shelves] : []),
                    ], [
                        [
                            ...self::roomDoor('landing-door', 130, $landing, "category-{$category->id}", 'library_floor', exit: true),
                            'open' => true,
                            'labelArgs' => $floor,
                        ],
                        self::lightSwitch(220, $lights),
                        // The same way out at the far end of the shelves,
                        // so a long room needn't be walked back.
                        [
                            ...self::roomDoor('far-door', $width - 130, $landing, "category-{$category->id}", 'library_floor'),
                            'open' => true,
                            'labelArgs' => $floor,
                        ],
                    ]),
                    'labelArgs' => self::categoryName($category),
                ];
            }
        }

        return $scenes;
    }

    /** The Library hall's shelves, as the Books page has them: the
     * forgotten books, the favourites and, when one is on, the season's or
     * the month's. Each holds up to LIBRARY_HALL_SHELF; an empty one isn't
     * put up. */
    private static function hallShelves(): array
    {
        $all = Book::count();
        $theme = HandleInertiaRequests::getCurrentTheme();
        $seasonal = match (true) {
            $theme !== '' => [
                'themed',
                ThemeBooks::count($theme),
                "messages.games.world.shelves.{$theme}",
                [],
            ],
            MonthBooks::isActive() => [
                'month',
                MonthBooks::getBookIds()->count(),
                'messages.books.month_books',
                ['month' => MonthBooks::monthName()],
            ],
            default => null,
        };
        $lists = [
            ['forgotten', $all, 'messages.games.world.shelves.forgotten', []],
            ['popular', $all, 'messages.games.world.shelves.popular', []],
            ...($seasonal ? [$seasonal] : []),
        ];

        $shelves = [];
        $from = self::LIBRARY_SHELVES_FROM;
        foreach ($lists as [$category, $count, $label, $args]) {
            if ($count === 0) {
                continue;
            }
            $shelf = [
                ...self::shelf($category, $category, min($count, self::LIBRARY_HALL_SHELF), $from),
                'label' => $label,
                ...($args ? ['labelArgs' => $args] : []),
            ];
            $shelves[] = $shelf;
            $from = self::shelfEnd($shelf) + 80;
        }

        return $shelves;
    }

    /** The hall's movie rack on the front wall: the Movies dialog's
     * favourites (MovieCastController::favoritesPage()), up to
     * LIBRARY_MOVIE_SHELF, or null with none. */
    private static function movieShelf(): ?array
    {
        // Counted live, as hallShelves() counts the books, not picked once
        // a day (pickedToday()): a movie favourited at the podium is
        // on the rack the next visit, as that page promises.
        $count = min(MovieFavorite::count(), self::LIBRARY_MOVIE_SHELF);

        return $count === 0 ? null : [
            ...self::shelf('movies', null, $count, self::LIBRARY_SHELVES_FROM, 'front'),
            'holds' => 'movies',
            // The whole rack in one page of movie-cast.favorites.index.
            'perPage' => self::LIBRARY_MOVIE_SHELF,
            'label' => 'messages.games.world.shelves.movies',
        ];
    }

    /** The movie podium, a tall old-library lectern, on a room's back
     * wall (onWall() moves it), centred on `x`: it opens the Movies
     * dialog (interactions/moviePodium.js), to look up a movie's cast and
     * trailer and add it to the rack. There with no favourites too, since
     * that's where they're added. */
    private static function moviePodium(int $x): array
    {
        return self::toy(self::MOVIE_PODIUM, $x, 0, null, 'movie_podium', [
            'type' => 'movie_podium', 'movie_podium' => 'movies',
            'model' => 'movie-podium', 'size' => self::MOVIE_PODIUM_SIZE,
        ]);
    }

    /** A category room's shelves of `count` books: one bookcase along the
     * back wall from LIBRARY_SHELVES_FROM, or, longer than
     * LIBRARY_WALL_SHELF, its first half of columns there and the rest
     * along the front from as far in, as you face it. */
    private static function categoryShelves(string $category, int $count): array
    {
        $shelf = self::shelf('books', $category, $count, self::LIBRARY_SHELVES_FROM);
        if (self::shelfEnd($shelf) - $shelf['x'] <= self::LIBRARY_WALL_SHELF) {
            return [$shelf];
        }
        $back = (int) ceil($count / self::LIBRARY_SHELF_ROWS / 2) * self::LIBRARY_SHELF_ROWS;

        return [
            self::shelf('books', $category, $back, self::LIBRARY_SHELVES_FROM),
            self::shelf('books-front', $category, $count - $back, self::LIBRARY_SHELVES_FROM, 'front', $back),
        ];
    }

    /** A bookcase on a room's `wall` (back unless it says), from `from`
     * along it as you face it (not turned into the room's x, as onWall()
     * turns a point: a bookcase is laid out along its wall): `count` books
     * of the Books pages' list `category` (books.category, `perPage` a
     * page; none for a rack that `holds` something else), from its
     * `first`, `rows` high and a book every `span` along.
     * The client fetches the books as they come into view;
     * scenes/bookshelf.js lays them out the same way (shelfEnd()). */
    private static function shelf(string $id, ?string $category, int $count, int $from, string $wall = 'back', int $first = 0): array
    {
        return [
            'id' => $id,
            ...($category === null ? [] : ['category' => $category]),
            'count' => $count,
            'x' => $from,
            'rows' => self::LIBRARY_SHELF_ROWS,
            'span' => self::LIBRARY_BOOK_SPAN,
            'perPage' => BookController::PER_PAGE,
            ...($first ? ['first' => $first] : []),
            ...($wall === 'back' ? [] : ['wall' => $wall]),
        ];
    }

    /** Where `shelf` ends along its wall (as bookshelf.js shelfEnd()). */
    private static function shelfEnd(array $shelf): int
    {
        return $shelf['x'] + (int) ceil($shelf['count'] / $shelf['rows']) * $shelf['span'];
    }

    /** A warm lamp (a point light) at x, y, z. With an `emoji` it's drawn
     * as that, glowing while it's on; otherwise it's unseen unless a toy is
     * its bulb (a `light` naming only it). */
    private static function lamp(string $id, int $x, int $y, int $z, ?string $emoji = null): array
    {
        return [
            'id' => $id,
            'x' => $x,
            'y' => $y,
            'z' => $z,
            'color' => '#fcd34d',
            'intensity' => 1.3,
            ...($emoji ? ['emoji' => $emoji] : []),
        ];
    }

    /** A flickering flame (a point light) at x, y, z: where its toy (a
     * candle, a fire) burns, which the room hangs it in. */
    private static function flame(string $id, int $x, int $y, int $z, string $color, float $intensity): array
    {
        return ['id' => $id, 'x' => $x, 'y' => $y, 'z' => $z, 'color' => $color, 'intensity' => $intensity, 'flicker' => true];
    }

    /** The candles in the Cockroach's sconces in a room `size` across, by
     * id: [wall, x along it] (onWall()), up the wall at SCONCE_Y. */
    private static function sconceFlames(array $sconces, array $size): array
    {
        return array_map(
            fn ($id, $at) => self::onWall($at[0], $size, self::flame($id, $at[1], self::SCONCE_Y, 0, '#f59e0b', 1.1)),
            array_keys($sconces),
            $sconces,
        );
    }

    /** The sconces those candles burn in, each switching its own. */
    private static function sconceToys(array $sconces, array $size): array
    {
        return array_map(
            fn ($id, $at) => self::onWall($at[0], $size, self::toy($id, $at[1], 0, '🕯️', 'sconce', ['y' => self::SCONCE_Y, 'size' => 50, 'move' => 'wiggle', 'light' => $id])),
            array_keys($sconces),
            $sconces,
        );
    }

    /** The Exhibit's sound buttons (EXHIBIT_BUTTONS) in a room `size`
     * across. Each toots as Guster: the `board`th of the day's
     * exhibitSounds(), which scenes() gives it as its `clip`, or his own
     * toot if there aren't that many. Everyone in the room hears it
     * (`shared`, as the auditorium's instruments). */
    private static function soundButtons(array $size): array
    {
        return array_map(
            fn ($n, $at) => self::onWall($at[1], $size, self::toy('sound-'.($n + 1), $at[2], 0, $at[0], 'sound_button', [
                'y' => 110, 'size' => 60, 'move' => 'wiggle', 'toot' => 'guster', 'board' => $n, 'shared' => true,
            ])),
            array_keys(self::EXHIBIT_BUTTONS),
            self::EXHIBIT_BUTTONS,
        );
    }

    /** A ceiling light over the middle of a Library room `$width` wide. */
    private static function ceilingLamp(int $width): array
    {
        return self::lamp('ceiling', intdiv($width, 2), self::LIBRARY_LAMP_Y, self::LIBRARY_CEILING_Z);
    }

    /** Reading lamps hung evenly over the shelves from `$from` to `$to`
     * along `$wall` of a room `$size` across (onWall()): one per
     * LIBRARY_LAMP_SPACING, at least one and at most `$max`. */
    private static function readingLamps(int $from, int $to, int $max, string $wall = 'back', array $size = []): array
    {
        $count = max(1, min($max, (int) ceil(($to - $from) / self::LIBRARY_LAMP_SPACING)));
        $step = ($to - $from) / $count;
        $id = $wall === 'back' ? 'reading-' : "reading-{$wall}-";

        return array_map(
            fn (int $i) => self::onWall($wall, $size, self::lamp($id.($i + 1), (int) round($from + ($i + 0.5) * $step), self::LIBRARY_LAMP_Y, self::LIBRARY_LAMP_Z)),
            range(0, $count - 1),
        );
    }

    /** A bulb on a room's back wall (onWall() moves it), `y` up it, that is the room's `lamp`
     * and its switch, or the switch for all of `$lights`. */
    private static function lampSwitch(int $x, int $y, array $lights = ['lamp']): array
    {
        return self::toy('lamp-switch', $x, 0, '💡', 'lamp', ['y' => $y, 'size' => 50, 'move' => 'wiggle', 'light' => count($lights) === 1 ? $lights[0] : $lights]);
    }

    /** A switch near the open front of a room that turns all of `$lights`
     * on or off together. */
    private static function lightSwitch(int $x, array $lights): array
    {
        return self::toy('light-switch', $x, 390, '💡', 'light_switch', ['size' => 60, 'move' => 'wiggle', 'light' => array_column($lights, 'id')]);
    }

    /** Stairs up (`$up`) or down to `$to` in a room `size` across,
     * arriving at the stairs going back. Up is on the right wall, down on
     * the left, each STAIRS_FROM_BACK out from the back wall; down is the
     * way out. A door with `stairs` is drawn as a spiral staircase
     * (staircase.js), not as its emoji, and the Butt climbs it. Coming
     * up or down, you face the back (`arriveFacing`), where a landing's
     * doors are, not the stairs. */
    private static function stairs(bool $up, string $to, array $size): array
    {
        $id = $up ? 'upstairs' : 'downstairs';

        return [
            ...self::roomDoor(
                $id,
                // Along each wall as you face it: the right runs out from
                // the back, the left toward it.
                $up ? self::STAIRS_FROM_BACK : $size['d'] - self::STAIRS_FROM_BACK,
                $to,
                $up ? 'downstairs' : 'upstairs',
                exit: ! $up,
                wall: $up ? 'right' : 'left',
                size: $size,
                key: "messages.games.world.doors.{$id}",
            ),
            'stairs' => $up ? 'up' : 'down',
            'arriveFacing' => 'back',
        ];
    }

    /** A category's name as the Books pages show it, for a label's
     * `:name`. */
    private static function categoryName(Category $category): array
    {
        return ['name' => Str::ucfirst($category->name)];
    }

    /** A building on the road you can go into, named `places.<label>`,
     * leading to its room's `front-door`. Its sign is its `emoji`, or a
     * `cast` member over its door instead. Its front door is plain
     * wood, or the `door` named from DOORS. */
    private static function roadDoor(string $id, int $x, string $side, ?string $emoji, string $label, string $to, ?string $cast = null, ?string $door = null, ?string $facade = null): array
    {
        return [
            'id' => $id,
            'type' => 'door',
            'x' => $x,
            'side' => $side,
            ...($cast ? ['cast' => $cast] : ['emoji' => $emoji]),
            'label' => "messages.games.world.places.{$label}",
            'to' => $to,
            'toSpot' => 'front-door',
            ...($door ? ['door' => $door] : []),
            ...($facade ? ['facade' => $facade] : []),
        ];
    }

    /**
     * `thing` laid out as if on the back wall (`x` along it, `z` out from
     * it, 0 if it doesn't say) moved onto `wall` of a room `size` ({ w, d })
     * across, as views.js fromView() turns a point: `x` runs along that wall
     * left to right as you face it, and `z` out from it into the room. On
     * any wall but the back it names its `wall`, so it's drawn facing out
     * from it. Works for anything with an `x`: an interactable, a photo, a
     * light, an entertainment center, a counter or a fireplace.
     */
    private static function onWall(string $wall, array $size, array $thing): array
    {
        if ($wall !== 'back' && ! isset($size['w'], $size['d'])) {
            throw new InvalidArgumentException("A thing on the {$wall} wall needs the room's size.");
        }
        $along = $thing['x'];
        $out = $thing['z'] ?? 0;
        [$x, $z] = match ($wall) {
            'back' => [$along, $out],
            'right' => [$size['w'] - $out, $along],
            'front' => [$size['w'] - $along, $size['d'] - $out],
            'left' => [$out, $size['d'] - $along],
        };

        return [
            ...$thing,
            'x' => $x,
            'z' => $z,
            ...($wall === 'back' ? [] : ['wall' => $wall]),
        ];
    }

    /** A room named `places.<label>`, seen ROOM_FRAME wide. */
    private static function room(string $label, array $room, array $interactables): array
    {
        return [
            'kind' => 'room',
            'label' => "messages.games.world.places.{$label}",
            'frame' => self::ROOM_FRAME,
            ...$room,
            'interactables' => $interactables,
        ];
    }

    /** A door `at` along `wall` of a room `size` across (onWall()), named
     * `doors.outside` if it leads out to the road, `places.<label>` after
     * the room it leads to, or by the lang `key` it's given; with a `look`
     * (ROOM_DOORS) it's drawn as a hint at that room. */
    private static function roomDoor(string $id, int $at, string $to, string $toSpot, ?string $label = null, bool $exit = false, string $wall = 'back', array $size = [], ?string $key = null, ?string $look = null): array
    {
        return [
            ...self::onWall($wall, $size, ['x' => $at]),
            'id' => $id,
            'type' => 'door',
            // A door names its wall even on the back.
            'wall' => $wall,
            'emoji' => '🚪',
            'label' => $key ?? ($to === 'road'
                ? 'messages.games.world.doors.outside'
                : "messages.games.world.places.{$label}"),
            'to' => $to,
            'toSpot' => $toSpot,
            ...($exit ? ['exit' => true] : []),
            ...($look ? ['look' => $look] : []),
        ];
    }

    /** Game `slug` in a room, drawn as its `emoji` or `cast` (`$look`),
     * or as a `model` with them on its card. `titled: false` leaves off
     * the gold name over it. */
    private static function game(string $slug, int $x, int $z, array $look): array
    {
        return ['id' => $slug, 'type' => 'game', 'x' => $x, 'z' => $z, 'game' => $slug, ...$look];
    }

    /** A clock on the back wall (onWall() moves it). `face` is one of CLOCKS; `sound` is `tick` or `bell`. */
    private static function clock(int $n, int $x, string $face, string $sound, int $y): array
    {
        return [
            'id' => "clock-{$n}",
            'type' => 'toy',
            'x' => $x,
            'z' => 0,
            'face' => $face,
            'label' => "messages.games.world.toys.clock_{$face}",
            'y' => $y,
            'size' => 72,
            'move' => 'wiggle',
            'sound' => $sound,
        ];
    }

    /** A picture on a room's back wall (onWall() moves it), its bottom `y` up it: `src`
     * `w` × `h` (the photo's own shape), in one of PICTURE_FRAMES or on a
     * plain panel. The room draws it as an image over that, the way a book
     * cover sits on a shelf. Named `toys.<key>`, and it says
     * `toys.<key>_line`. */
    private static function picture(string $id, int $x, int $y, string $src, int $w, int $h, string $key, ?string $frame = null): array
    {
        return [
            'id' => $id,
            'type' => 'toy',
            'x' => $x,
            'z' => 0,
            'y' => $y,
            'image' => ['src' => $src, 'w' => $w, 'h' => $h, ...($frame ? ['frame' => $frame] : [])],
            'label' => "messages.games.world.toys.{$key}",
            'line' => "messages.games.world.toys.{$key}_line",
            'sound' => 'hiss',
        ];
    }

    /** The month's collage as a priceless painting on a room's back wall
     * (onWall() moves it), COLLAGE_ART in an ornate frame, centred on `x`:
     * scenes() hangs the collage's pictures in it, laid out as on its
     * page; blank while there's none. */
    private static function collageArt(int $x): array
    {
        $art = self::COLLAGE_ART;
        $month = MonthBooks::monthName(CarbonImmutable::now(config('app.local_timezone'))->startOfMonth()->addMonth());

        return [
            'id' => 'collage-art',
            'type' => 'toy',
            'x' => $x,
            'z' => 0,
            'y' => $art['y'],
            'image' => ['w' => $art['w'], 'h' => $art['h'], 'frame' => 'ornate', 'from' => 'collage'],
            // As the Collages page says it: the collage being made is next
            // month's.
            'label' => 'messages.collage.single_for_month',
            'labelArgs' => ['month' => $month],
            'line' => 'messages.games.world.toys.collage_art_line',
            'lineArgs' => ['month' => $month],
            'sound' => 'fanfare',
        ];
    }

    /** A photo frame on a room's back wall (onWall() moves it), its bottom `y` up it, `w` ×
     * `h`, filled with one of the photos `from` names (`['book' =>
     * '<slug>']`, that book's pictures, or `['search' => '<term>']`, the
     * pictures on pages mentioning it), picked once a day by
     * scenes(); blank if there's none to give it. In one of PICTURE_FRAMES,
     * or on a plain panel. A room's `photos` are decor: nothing to tap. */
    private static function photoFrame(string $id, int $x, int $y, int $w, int $h, array $from, ?string $frame = null): array
    {
        return [
            'id' => $id,
            'x' => $x,
            'y' => $y,
            'image' => ['w' => $w, 'h' => $h, ...($frame ? ['frame' => $frame] : [])],
            'from' => $from,
        ];
    }

    /** A prop to play with, named `toys.<key>`; with `line: true` in `$does`
     * it says `toys.<key>_line`. Drawn as `emoji`, or with none, as what
     * `$does` says (a `model`). */
    private static function toy(string $id, int $x, int $z, ?string $emoji, string $key, array $does = []): array
    {
        $line = $does['line'] ?? false;
        unset($does['line']);

        return [
            'id' => $id,
            'type' => 'toy',
            'x' => $x,
            'z' => $z,
            ...($emoji !== null ? ['emoji' => $emoji] : []),
            'label' => "messages.games.world.toys.{$key}",
            ...$does,
            ...($line ? ['line' => "messages.games.world.toys.{$key}_line"] : []),
        ];
    }

    /** A flat-screen TV on a room's back wall (onWall() moves it), its bottom `y` up it (a
     * black panel, `screen` units wide and high). scenes() tunes it to a
     * few of the family's videos (`channels`); with none it says
     * `toys.tv_line`. */
    private static function tv(string $id, int $x, int $y): array
    {
        return [
            'id' => $id,
            'type' => 'tv',
            'x' => $x,
            'z' => 0,
            'y' => $y,
            'screen' => ['w' => 192, 'h' => 108],
            'label' => 'messages.games.world.toys.tv',
            'line' => 'messages.games.world.toys.tv_line',
        ];
    }

    /** A kitchen counter against the back wall (onWall() moves it) from x `from` to `to`,
     * KITCHEN_COUNTER in size, with KITCHEN_CABINETS over it. */
    private static function kitchenCounter(int $from, int $to): array
    {
        return [
            'x' => intdiv($from + $to, 2),
            'w' => $to - $from,
            ...self::KITCHEN_COUNTER,
            'upper' => self::KITCHEN_CABINETS,
        ];
    }

    /** An entertainment center against the back wall (onWall() moves it), its middle `x` along
     * it, ENTERTAINMENT_CENTER in size. */
    private static function entertainmentCenter(int $x): array
    {
        return ['x' => $x, ...self::ENTERTAINMENT_CENTER];
    }

    /** An old wooden radio (three/antiqueRadio.js draws it), `y` up a room's
     * wall or on top of something (0 on the floor). scenes() tunes it to a
     * few of the family's songs (`songs`); with none, or the music turned
     * off, it says `toys.radio_line`. */
    private static function radio(string $id, int $x, int $z, int $y = 0, int $size = 60): array
    {
        return [
            'id' => $id,
            'type' => 'radio',
            'x' => $x,
            'z' => $z,
            'y' => $y,
            'size' => $size,
            'emoji' => '📻',
            'model' => 'radio',
            'label' => 'messages.games.world.toys.radio',
            'line' => 'messages.games.world.toys.radio_line',
        ];
    }

    /** A pipe organ against a room's back wall (onWall() moves it), its
     * middle at `x` (three/pipeOrgan.js draws it, scenes/organLayout.js
     * sizes it, and the Butt can't walk into it). Each of its keyboard's
     * ORGAN_ZONES is a button of its own that plays the key it's pressed
     * on; using the organ as a whole plays a chord. */
    private static function organ(string $id, int $x): array
    {
        return [
            'id' => $id,
            'type' => 'organ',
            'x' => $x,
            'z' => 0,
            // Where the Butt stands to play it: clear of its keydesk and
            // pedals, the Butt's own half-width out (useRoom.js keeps it
            // off them).
            'stand' => 200,
            'label' => 'messages.games.world.toys.organ',
            'zones' => array_map(fn ($zone) => "messages.games.world.toys.organ_{$zone}", self::ORGAN_ZONES),
        ];
    }

    /** A harp standing on the floor, facing out (three/harp.js draws it,
     * scenes/harpLayout.js sizes it). A strum across its strings plucks
     * each one it crosses; using the harp as a whole runs up them all. */
    private static function harp(string $id, int $x, int $z): array
    {
        return [
            'id' => $id,
            'type' => 'harp',
            'x' => $x,
            'z' => $z,
            // Where the Butt stands to play it: clear of its frame, its
            // own half-width out.
            'stand' => 120,
            'label' => 'messages.games.world.toys.harp',
        ];
    }

    /** A bass drum hung on its side in a cradle, its head facing out
     * (three/bassDrum.js draws it, scenes/drumLayout.js sizes it). A hit
     * on its head booms, deeper nearer the middle; using the drum as a
     * whole hits the middle. */
    private static function drum(string $id, int $x, int $z): array
    {
        return [
            'id' => $id,
            'type' => 'drum',
            'x' => $x,
            'z' => $z,
            // Where the Butt stands to hit it: clear of its cradle (the
            // Butt keeps off it, useRoom.js), its own half-width out.
            'stand' => 170,
            'label' => 'messages.games.world.toys.bass_drum',
        ];
    }

    /** Instrument `thing` stood on the auditorium's stage, the Butt playing
     * it from the floor in front (`stand` out past the stage's edge).
     * Curtain `$curtain` hides it while that curtain is drawn. */
    private static function onStage(array $thing, string $curtain): array
    {
        return [
            ...$thing,
            'y' => self::STAGE['h'],
            'stand' => self::STAGE['d'] + 40 - $thing['z'],
            'onStage' => true,
            'curtain' => $curtain,
        ];
    }

    /** The stage curtain, `w` across the front of the stage, from the
     * stage up to the top of the walls (scenes/stage.js draws it): a tap
     * draws it shut, or open again. Hidden with the back wall, as the stage
     * is, so turned to face the front it doesn't stand in the way. */
    private static function curtain(string $id, int $w): array
    {
        return [
            'id' => $id,
            'type' => 'curtain',
            'x' => intdiv($w, 2),
            'y' => self::STAGE['h'],
            'z' => self::STAGE['d'],
            'w' => $w,
            'against' => 'back',
            'stand' => 60,
            'label' => 'messages.games.world.toys.curtain',
        ];
    }

    /** A spotlight's light at `x`, shining down onto the stage under it
     * (a `spot`, RoomScene.js). Its toy (a `spotlight` model) is its bulb,
     * so the light hangs there. */
    private static function spotlight(string $id, int $x): array
    {
        return [
            'id' => $id,
            'x' => $x,
            'y' => self::SPOTLIGHT['y'],
            'z' => self::SPOTLIGHT['z'],
            'color' => '#fff3d1',
            'intensity' => 2.4,
            'spot' => ['x' => $x, 'y' => self::STAGE['h'], 'z' => self::SPOTLIGHT['aim']],
            'against' => 'back',
        ];
    }

    /** A row of the auditorium's chairs (scenes/stage.js), `z` out from the
     * back wall, facing the stage, a chair every SEAT_PITCH from x `from`
     * to `to`. */
    private static function seatRow(int $z, int $from, int $to): array
    {
        return ['z' => $z, 'from' => $from, 'to' => $to, 'pitch' => self::SEAT_PITCH];
    }

    /** A minigame (one of MINIGAMES) played where it stands, drawn as
     * `emoji`, named by minigameKey() and explained by its `_line` as its
     * card opens. Titled like a game. Its `score` is the words its card
     * gives the score in (`_score`), their `:score` left for the card to
     * fill in, or null for one that ends on words of its own. `$does` adds to it, or changes its
     * size: `y` hangs it up the back wall (with `z` 0). */
    private static function minigame(string $minigame, int $x, int $z, string $emoji, array $does = []): array
    {
        $key = self::minigameKey($minigame);

        return [
            'id' => $minigame,
            'type' => 'minigame',
            'minigame' => $minigame,
            'x' => $x,
            'z' => $z,
            'size' => 90,
            'emoji' => $emoji,
            'titled' => true,
            'label' => $key,
            'labelArgs' => self::childArgs(),
            'line' => "{$key}_line",
            'lineArgs' => self::childArgs(),
            'score' => "{$key}_score",
            ...$does,
        ];
    }

    /** Who the site is for, for a minigame's words that name them (`:name`).
     * @return array{name: string} */
    private static function childArgs(): array
    {
        return ['name' => config('app.child_name')];
    }

    /** Minigame `name`'s lang key (`minigames.toot_catch`). */
    private static function minigameKey(string $minigame): string
    {
        return 'messages.games.world.minigames.'.str_replace('-', '_', $minigame);
    }

    /** Minigame `name`'s translated name, as a shared score gives it. */
    public static function minigameName(string $minigame): string
    {
        return __(self::minigameKey($minigame), self::childArgs());
    }

    /** What a shared score of minigame `name` says, calling the game `$game`
     * (its link): its own `_shared` words, chosen by the score, where it has
     * them (one that isn't about points), or null for the usual "I scored". */
    public static function minigameShared(string $minigame, int $score, string $game): ?string
    {
        $key = self::minigameKey($minigame).'_shared';

        return Lang::has($key)
            ? trans_choice($key, $score, ['game' => $game, ...self::childArgs()])
            : null;
    }

    /** Where the launcher of a game (`$kind` `game`, by slug) or a
     * minigame (`minigame`, by name) stands: its scene and its id there,
     * the spot a shared score's link arrives at. Null if it isn't placed. */
    public static function whereIs(string $kind, string $name): ?array
    {
        return self::findIn(self::definitions(), $kind, $name);
    }

    /** Where a game or minigame is played, as a shared score tells it
     * mid-sentence: its room's `where` line, the room's `places` key under
     * `where` ("the Bathroom at the Butt's House", "the street"). Null for
     * one not placed, or in a room with no such line. */
    public static function whereIsSaid(string $kind, string $name): ?string
    {
        $definitions = self::definitions();
        $place = self::findIn($definitions, $kind, $name);
        if ($place === null) {
            return null;
        }

        return self::said($definitions[$place['scene']]);
    }

    /** Scene `$id` as an invite names it mid-sentence: its `where` line
     * ("the Kitchen at the Butt's House"), or its label where it has none.
     * Null for a scene that isn't in the world. */
    public static function sceneSaid(string $id): ?string
    {
        $scene = self::definitions()[$id] ?? null;
        if ($scene === null) {
            return null;
        }

        return self::placeSaid($scene);
    }

    /** A scene as it's named mid-sentence: its `where` line, or its label
     * where it has none. */
    private static function placeSaid(array $scene): string
    {
        return self::said($scene) ?? self::translate($scene)['label'];
    }

    /** A scene's `where` line: its `places` key under `where`, or null. */
    private static function said(array $scene): ?string
    {
        $key = str_replace('.places.', '.where.', $scene['label']);

        return Lang::has($key) ? __($key) : null;
    }

    /** whereIs() in `$definitions`, so a caller can share one build of them. */
    private static function findIn(array $definitions, string $kind, string $name): ?array
    {
        // A game's score shares as a minigame (issue #144: every game plays
        // in the world). Its launcher is still a game.
        if ($kind === 'minigame' && array_key_exists($name, GameController::games())) {
            $kind = 'game';
        }

        foreach ($definitions as $sceneId => $scene) {
            foreach ($scene['interactables'] as $item) {
                if ($item['type'] === $kind && ($item[$kind] ?? null) === $name) {
                    return ['scene' => $sceneId, 'spot' => $item['id']];
                }
            }
        }

        return null;
    }

    /** A cast member living in a room, as a toy: its id is its cast id. */
    private static function resident(string $cast, int $x, int $z, array $does = []): array
    {
        return [
            'id' => $cast,
            'type' => 'toy',
            'x' => $x,
            'z' => $z,
            'cast' => $cast,
            'label' => "messages.games.cast.{$cast}",
            ...$does,
        ];
    }

    public static function scenes(): array
    {
        $games = GameController::games();
        $definitions = self::definitions();
        // The billboard's games, and a TV's channels and a radio's songs:
        // each of those asked for once, and only if a scene has one.
        $tuned = ['gameList' => self::gameList($definitions, $games)];
        $tune = function (string $what) use (&$tuned) {
            return $tuned[$what] ??= self::$what();
        };
        // Each photo source's pictures today, enough for every frame in the
        // world that names it, handed out in turn so frames sharing one
        // differ.
        $photos = self::photoFrames($definitions)
            ->map(fn ($frames) => collect(self::photos($frames->first()['from'], $frames->count())));

        return collect($definitions)
            ->map(fn ($scene) => [
                ...self::translate($scene),
                ...(isset($scene['shelves'])
                    ? ['shelves' => array_map(fn ($shelf) => self::translate($shelf), $scene['shelves'])]
                    : []),
                ...(isset($scene['photos'])
                    ? ['photos' => array_map(fn ($frame) => self::hang($frame, $photos), $scene['photos'])]
                    : []),
                'interactables' => array_map(
                    fn ($item) => self::resolve($item, $games, $tune),
                    $scene['interactables'],
                ),
            ])
            ->all();
    }

    private static function resolve(array $item, array $games, callable $tune): array
    {
        if (isset($item['clip'])) {
            $item['clip'] = Sound::urlForPath($item['clip']);
        }

        if (isset($item['board'])) {
            $sound = $tune('exhibitSounds')[$item['board']] ?? null;
            unset($item['board']);
            $item = self::translate($item);

            return $sound === null ? $item : [...$item, 'label' => $sound['title'], 'clip' => $sound['clip']];
        }

        if ($item['type'] === 'tv') {
            return [...self::translate($item), 'channels' => $tune('channels')];
        }

        if ($item['type'] === 'radio') {
            return [...self::translate($item), 'songs' => $tune('songs')];
        }

        if ($item['type'] === 'billboard') {
            return [...self::translate($item), 'games' => $tune('gameList')];
        }

        if (($item['image']['from'] ?? null) === 'collage') {
            unset($item['image']['from']);
            $item['image'] = [...$item['image'], ...$tune('collage')];

            return self::translate($item);
        }

        if ($item['type'] === 'organ') {
            return [...self::translate($item), 'zones' => array_map(fn ($zone) => __($zone), $item['zones'])];
        }

        if ($item['type'] === 'game') {
            $game = $games[$item['game']];
            $item['label'] = $game['name'];
            // What the confirm card shows, in the shape it already takes.
            $item['card'] = [
                'slug' => $item['game'],
                'name' => $game['name'],
                ...(isset($game['figure'])
                    ? ['figure' => $game['figure']]
                    : ['emoji' => $game['emoji']]),
                'description' => $game['description'],
                ...(isset($item['cast'])
                    ? ['cast' => $item['cast']]
                    : ['landmark' => $item['emoji']]),
            ];

            return $item;
        }

        return self::translate($item);
    }

    /** Every game and minigame standing in the world, in the order they're
     * placed, as the billboard lists them: where each is (its `scene`, and
     * its id there, `spot`), its `name`, what it's about (`line`, as its
     * own card says it), its `place` in words, and its icon (`emoji`,
     * `figure` or `cast`). Read from `$definitions`, so placing a game is
     * all it takes to list it.
     *
     * @return list<array<string, string>> */
    private static function gameList(array $definitions, array $games): array
    {
        $list = [];
        foreach ($definitions as $sceneId => $scene) {
            foreach ($scene['interactables'] as $item) {
                if (! in_array($item['type'], ['game', 'minigame'], true)) {
                    continue;
                }
                $from = $item['type'] === 'game' ? $games[$item['game']] : self::translate($item);
                $list[] = [
                    'scene' => $sceneId,
                    'spot' => $item['id'],
                    'name' => $from['name'] ?? $from['label'],
                    'line' => $from['description'] ?? $from['line'],
                    'place' => self::placeSaid($scene),
                    ...array_intersect_key($from, array_flip(['emoji', 'figure', 'cast'])),
                ];
            }
        }

        return $list;
    }

    /** A few of the family's uploaded videos, picked at random once a day,
     * for a TV: only pages anyone can see on the Photos page (not blocked),
     * and not YouTube links, which play on their pages. Paths are the media
     * URLs Page gives. */
    private static function channels(): array
    {
        return self::pickedToday('channels', fn () => Page::query()
            ->notBlocked()
            ->whereNotNull('media_poster')
            ->where('media_poster', '!=', '')
            ->whereNull('video_link')
            ->with('book:id,title')
            ->inRandomOrder()
            ->limit(self::TV_CHANNELS)
            ->get()
            ->map(fn (Page $page) => [
                'id' => $page->id,
                'video' => $page->media_path,
                'poster' => $page->media_poster,
                'title' => $page->book?->title ?? '',
            ])
            ->all());
    }

    /** The month's collage, the newest one still on the Collages page (not
     * archived) with pictures in it, looked up once a day: its pictures
     * anyone can see, in the order they were added (as `tiles`, media
     * URLs), and the grid its page lays them out in (Collage::grid()).
     * Empty with none. */
    private static function collage(): array
    {
        return self::pickedToday('collage', function () {
            $tiles = Collage::query()
                ->current()
                ->whereHas('pages', fn ($pages) => $pages->notBlocked())
                ->latest()
                ->latest('id')
                ->first()
                ?->pages()
                ->notBlocked()
                ->orderByPivot('created_at')
                ->orderByPivot('id')
                ->limit(config('collage.max_pages'))
                ->get(['pages.id', 'pages.media_path'])
                ->pluck('media_path')
                ->all();

            return $tiles ? ['tiles' => $tiles, ...CollageLayout::grid(count($tiles))] : [];
        });
    }

    /** A few of the family's songs, picked at random once a day, for a
     * radio, with what the music player needs to play one. None while the
     * music is turned off: the player lives in the music flyout, which is
     * only there while it's on. Asked before the day's pick, so turning the
     * music back on never waits on a cached nothing. */
    private static function songs(): array
    {
        if (! self::settingOn('music_enabled')) {
            return [];
        }

        return self::pickedToday('songs', fn () => Song::query()
            ->inRandomOrder()
            ->limit(self::RADIO_STATIONS)
            ->get(['id', 'title', 'description', 'youtube_video_id', 'thumbnail_default', 'thumbnail_high'])
            ->toArray());
    }

    /** Whether site setting `$key` is on. A missing row counts as off. */
    private static function settingOn(string $key): bool
    {
        return (bool) (SiteSetting::where('key', $key)->first()?->value ?? false);
    }

    /** The recordings the Exhibit's buttons play, one each, picked at
     * random once a day from the sound library (not blocked): [title, clip
     * URL]. None while the Sounds page is turned off, asked before the
     * day's pick, as songs() does. */
    private static function exhibitSounds(): array
    {
        if (! self::settingOn('sounds_enabled')) {
            return [];
        }

        return self::pickedToday('exhibit-sounds', fn () => Sound::query()
            ->notBlocked()
            ->withAudio()
            ->inRandomOrder()
            ->limit(count(self::EXHIBIT_BUTTONS))
            ->get(['title', 'emoji', 'audio_path'])
            ->map(fn (Sound $sound) => [
                'title' => trim("{$sound->emoji} {$sound->title}"),
                'clip' => $sound->audio_path,
            ])
            ->all());
    }

    /** The sounds cast members toot instead of the fart, by cast id, as
     * URLs: Guster's are the sounds with his name in their title (issue
     * #164), looked up once a day, so a new one joins the next day. One
     * with none toots the fart. They're his voice in the world, not the
     * sound board, so they play even while the sound library is turned off
     * (`sounds_enabled`) or one of them is blocked there. */
    public static function castSounds(): array
    {
        return ['guster' => self::pickedToday('guster-sounds', fn () => Sound::query()
            ->where('title', 'like', '%guster%')
            ->withAudio()
            // His hello is what he says when tapped, not a toot.
            ->where('audio_path', 'not like', '%'.self::GUSTER_HELLO)
            ->orderBy('id')
            ->limit(self::CAST_SOUNDS_MAX)
            ->get(['audio_path'])
            ->pluck('audio_path')
            ->all())];
    }

    /** The key photo source `$photos` is known by: `book:<slug>` or
     * `search:<term>`. */
    private static function photoSource(array $photos): string
    {
        return self::photoKind($photos).':'.reset($photos);
    }

    /** Which kind of photo source `$photos` is: `book` or `search`. */
    private static function photoKind(array $photos): string
    {
        $kind = array_key_first($photos);

        return in_array($kind, ['book', 'search'], true)
            ? $kind
            : throw new InvalidArgumentException("Unknown photo source: {$kind}");
    }

    /** Up to `$count` pictures from photo source `$photos`, picked at
     * random once a day, from the image pages anyone can see on the Photos
     * page: a book's, or those its search for a term finds
     * (Page::mentioning()). */
    private static function photos(array $photos, int $count): array
    {
        return self::pickedToday(self::photoSource($photos).":{$count}", fn () => Page::query()
            ->notBlocked()
            ->when(
                self::photoKind($photos) === 'book',
                fn ($pages) => $pages->whereIn('book_id', Book::select('id')->where('slug', $photos['book'])),
                fn ($pages) => $pages->mentioning($photos['search']),
            )
            ->hasImage()
            ->inRandomOrder()
            ->limit($count)
            ->get(['id', 'media_path'])
            ->pluck('media_path')
            ->all());
    }

    /** Every room's photo frames in `$definitions`, grouped by
     * photoSource(). */
    private static function photoFrames(array $definitions): Collection
    {
        return collect($definitions)
            ->flatMap(fn ($scene) => $scene['photos'] ?? [])
            ->groupBy(fn ($frame) => self::photoSource($frame['from']));
    }

    private const SCENE_IDS_KEY = 'games-world.scene-ids';

    /** How long the scene ids are cached at most, s: a deploy that adds a
     * room in code is joinable within this long (a category is at once). */
    public const SCENE_IDS_TTL = 600;

    /**
     * Every scene's id, for the together channels (routes/channels.php),
     * which check one on every room change. Cached, since definitions()
     * queries the book categories each time it's built; the only ids that
     * change between deploys are the Library's category rooms, so a
     * category saved or deleted forgets them (Category::booted()).
     *
     * @return list<string>
     */
    public static function sceneIds(): array
    {
        return Cache::remember(
            self::SCENE_IDS_KEY,
            self::SCENE_IDS_TTL,
            fn () => array_keys(self::definitions())
        );
    }

    /** Forgets the cached scene ids (sceneIds()), so the next join reads
     * them afresh. */
    public static function forgetSceneIds(): void
    {
        Cache::forget(self::SCENE_IDS_KEY);
    }

    /** Whether togetherness is on. A missing row counts as off. */
    public static function togetherEnabled(): bool
    {
        return (bool) (SiteSetting::where('key', self::TOGETHER_SETTING)->first()?->value);
    }

    /** Forgets today's pick of photos for every frame, so the next visit
     * picks again (a seeder that has just added some). */
    public static function forgetPhotoPicks(): void
    {
        foreach (self::photoFrames(self::definitions()) as $source => $frames) {
            Cache::forget(self::dayPickKey("{$source}:{$frames->count()}"));
        }
    }

    /** Frame `$frame`, given the next of its source's pictures in
     * `$photos` (by photoSource()) as its `image.src`; once its source has
     * run out it hangs blank. */
    private static function hang(array $frame, Collection $photos): array
    {
        $src = $photos[self::photoSource($frame['from'])]->shift();
        unset($frame['from']);

        return $src === null ? $frame : [...$frame, 'image' => [...$frame['image'], 'src' => $src]];
    }

    /** What `$pick` chooses at random, once a day (Los Angeles time, like
     * the scheduler), cached as it is until midnight: the rest of the day's
     * visits run no query for it at all, and see it in the same order, so a
     * TV's channel numbers hold. Whatever it picks is kept, even a short or
     * empty pick, and what's blocked, deleted or added during the day waits
     * for the next pick (or the cache being cleared). The first pick stored
     * wins, so visitors who arrive together at midnight share one. */
    private static function pickedToday(string $key, Closure $pick): array
    {
        $today = CarbonImmutable::now(config('app.local_timezone'));
        $cacheKey = self::dayPickKey($key, $today);

        $picked = Cache::get($cacheKey);
        if ($picked === null) {
            $picked = $pick();
            if (! Cache::add($cacheKey, $picked, $today->endOfDay())) {
                $picked = Cache::get($cacheKey, $picked);
            }
        }

        return $picked;
    }

    /** The cache key of pick `$key` on `$day` (today, Los Angeles time). */
    private static function dayPickKey(string $key, ?CarbonImmutable $day = null): string
    {
        $day ??= CarbonImmutable::now(config('app.local_timezone'));

        return "games-world:day-picks:{$key}:{$day->toDateString()}";
    }

    /** A scene's or interactable's TRANSLATED fields, each filled in from
     * its `<field>Args` if it has them (a Library room's category name, a
     * floor's number). */
    private static function translate(array $thing): array
    {
        foreach (self::TRANSLATED as $field) {
            $args = $thing["{$field}Args"] ?? [];
            unset($thing["{$field}Args"]);
            if (isset($thing[$field])) {
                $thing[$field] = __($thing[$field], $args);
            }
        }

        return $thing;
    }
}
