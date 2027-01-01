// What a modelled prop takes up against its wall, per unit of its size (a
// model is built one unit tall, three/models.js): `w` across, `d` out from
// the wall, and `top`, the height a thrown thing lands on. The model
// builds itself to these (three/fridge.js, three/oven.js,
// three/microwave.js, three/washingMachine.js,
// three/grandfatherClock.js, three/armchair.js),
// so its hit box (roomLayout.js itemBox) and what lands on it
// (useThrowables.js) can't drift from how it's drawn. Light, with no Three.js, for the layout maths.
export const FOOTPRINTS = {
    // A tall fridge: its doors' handles stand a little proud of `d`.
    fridge: { w: 0.48, d: 0.18, top: 1 },
    // A range: its cooktop is level with the counters' worktop
    // (GamesWorld::KITCHEN_COUNTER), its backguard up from there.
    oven: { w: 1.09, d: 0.4, top: 0.84 },
    // A countertop microwave, wider than it is tall and shallow enough to
    // sit on a counter (GamesWorld::KITCHEN_COUNTER).
    microwave: { w: 1.5, d: 0.48, top: 1 },
    // A front-loading washer, its door's rim a little proud of `d`.
    "washing-machine": { w: 0.7, d: 0.36, top: 1 },
    // A tall case clock, its hood the deepest of it.
    "grandfather-clock": { w: 0.3, d: 0.14, top: 1 },
    // A wingback, across its rolled arms, shallow enough that the Butt
    // never walks into it, its cushion a little proud of `d`. A thrown
    // thing lands on its back, as a footprint is one block.
    armchair: { w: 0.8, d: 0.3, top: 1 },
    // A close-coupled toilet, with its bowl and seat projecting from the wall.
    toilet: { w: 0.62, d: 0.48, top: 0.48 },
    // A long enamel tub with its faucet and raised ledge against the wall.
    bathtub: { w: 1.35, d: 1, top: 0.62 },
    // Wall-mounted toilet roll and its holder.
    "toilet-roll": { w: 0.45, d: 0.23, top: 1 },
    // Guster's freestanding sound console, broad enough to read as a station.
    "sound-altar": { w: 0.95, d: 0.58, top: 0.82 },
    "exhibit-entry": { w: 0.96, d: 0.2, top: 1 },
    // The Library hall's tall movie podium: things thrown land on its desk.
    "movie-podium": { w: 0.55, d: 0.35, top: 0.66 },
    // The Garage's tool pegboard, flat on its wall.
    pegboard: { w: 1.6, d: 0.06, top: 1 },
    // The Garage door's console, flat on its wall, its push bar proud.
    "garage-button": { w: 0.62, d: 0.12, top: 1 },
    // The plumber's toolbox on the bathroom floor: things thrown land on
    // its lid, under the handle.
    toolbox: { w: 1.5, d: 0.75, top: 0.75 },
    // The bathroom's wall-hung urinal (Drinks in the Stomach), its bowl's
    // rim the deepest of it: things thrown land on its flush valve.
    urinal: { w: 0.42, d: 0.36, top: 1 },
    // The bedroom's bed (Sick in Bed), its head to the wall: things
    // thrown land on the covers.
    bed: { w: 1, d: 1.5, top: 0.48 },
};
