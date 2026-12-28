import { expect, it } from 'vitest'
import { z } from 'zod'

import { houseModelSchema } from '../model/schema'

/**
 * The server checks a change of the house file (`update-house-file`) with the same rules as this page. After a change of
 * `model/schema.ts`: `npx vitest run src/huis/__tests__/schema-file.spec.ts -u`.
 */
it('gives the server the rules of the house file', async () => {
  const rules = z.toJSONSchema(houseModelSchema, {
    override: ({ jsonSchema }) => {
      // What has a default may be left out.
      const { properties, required } = jsonSchema
      if (properties === undefined || required === undefined) return
      jsonSchema.required = required.filter((key) => {
        const property = properties[key]
        return typeof property !== 'object' || !('default' in property)
      })
    },
  })
  await expect(`${JSON.stringify(rules, null, 1)}\n`).toMatchFileSnapshot('../../../../backend/resources/house/house-file.schema.json')
})
