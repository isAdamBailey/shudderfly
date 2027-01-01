import BillboardCard from "../components/BillboardCard.vue";

/**
 * The billboard on the street: every game in the world (the interactable's
 * `games`, which the server lists from where they stand), each a way
 * straight to it (`ctx.visit`).
 */
export default {
    activate(item, ctx) {
        ctx.openCard(BillboardCard, {
            item,
            go: (game) => ctx.visit(game.scene, game.spot),
        });
    },
};
