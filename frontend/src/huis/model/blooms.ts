/** The colours a flower can have. By itself, so the worker that draws the materials does not carry the whole schema. */
export const bloomNames = ['white', 'pink', 'crimson', 'red', 'orange', 'yellow', 'lime', 'purple'] as const
export type Bloom = (typeof bloomNames)[number]
