import { describe, expectTypeOf, it } from 'vitest'
import type { components, operations } from '../src/client/schema'
import type {
  AtriumAbilities,
  AtriumDashboard,
  AtriumDashboardResponse,
  AtriumDashboardShare,
  AtriumIntegration,
  AtriumNavLive,
  AtriumPlacement,
  AtriumSearchResult,
  AtriumSearchSource,
  AtriumSettingsIndexResponse,
  AtriumSettingsPanelResponse,
  AtriumShellResponse,
  AtriumWidgetDefinition,
  AtriumWidgetSetting,
  ScreenData,
  Shell
} from '../src/types/atrium'
import dashboard from './fixtures/dashboard.json'
import screen from './fixtures/screen.json'
import screenTab from './fixtures/screen-tab.json'
import settings from './fixtures/settings.json'
import shell from './fixtures/shell.json'
import shellIntegrations from './fixtures/shell-integrations.json'

/*
 * The PHP suite writes these payloads from the API itself
 * (tests/Feature/Api/ContractFixturesTest.php). Each must satisfy the type
 * the layer reads it as, so a contract change fails here until the types
 * follow it.
 */

/*
 * TypeScript reads a JSON array of objects with different keys as one union
 * that gives each object every other object's keys as `?: undefined` (the
 * built-in theme's empty `properties` beside the others' token maps). The API
 * never sends those keys, so `Sent` drops them and keeps the keys an object
 * may leave out optional, which `exactOptionalPropertyTypes` (test/tsconfig)
 * then reads as absent rather than undefined.
 */
type Sent<T> = T extends readonly (infer Item)[]
  ? Sent<Item>[]
  : T extends object
    ? { [K in keyof T as [Exclude<T[K], undefined>] extends [never] ? never : K]: Sent<Exclude<T[K], undefined>> }
    : T

/*
 * A JSON import types `"permission": "owner"` as `string`, never as the
 * literal, so a fixture can only meet an enum field once the contract's
 * string literals are widened to `string`. Every other part of the shape is
 * still checked (the enum's own values are the PHP suite's to pin).
 */
type Widened<T> = T extends string
  ? string
  : T extends readonly (infer Item)[]
    ? Widened<Item>[]
    : T extends object
      ? { [K in keyof T]: Widened<T[K]> }
      : T

type Schemas = components['schemas']

describe('the API contract fixtures', () => {
  it('shell.json is a shell response', () => {
    expectTypeOf<Sent<typeof shell>>().toExtend<AtriumShellResponse>()
  })

  it('shell-integrations.json is a shell response with integrations, search sources and live nav keys', () => {
    expectTypeOf<Sent<typeof shellIntegrations>>().toExtend<AtriumShellResponse>()
    expectTypeOf<Sent<typeof shellIntegrations.data.integrations[number]>>().toExtend<AtriumIntegration>()
    expectTypeOf<Sent<typeof shellIntegrations.data.search.sources[number]>>().toExtend<AtriumSearchSource>()
    expectTypeOf<Sent<NonNullable<typeof shellIntegrations.data.navigation[3]['items'][0]['live']>>>().toExtend<AtriumNavLive>()
  })

  it('a shell response requires the integration keys', () => {
    expectTypeOf<{ min_length: number }>().not.toExtend<AtriumShellResponse['data']['search']>()
    expectTypeOf<AtriumShellResponse['data']>().toHaveProperty('integrations')
  })

  it('dashboard.json is a dashboard response', () => {
    expectTypeOf<Sent<typeof dashboard>>().toExtend<Widened<AtriumDashboardResponse>>()
  })

  it('a dashboard carries uuid, is_global, owned and permission, and the share and clone abilities', () => {
    expectTypeOf<AtriumDashboard>().toHaveProperty('uuid')
    expectTypeOf<AtriumDashboard>().toHaveProperty('is_global')
    expectTypeOf<AtriumDashboard>().toHaveProperty('owned')
    expectTypeOf<AtriumDashboard['permission']>().toEqualTypeOf<'owner' | 'edit' | 'view'>()
    expectTypeOf<AtriumAbilities>().toEqualTypeOf<{ update: boolean, delete: boolean, share: boolean, clone: boolean }>()
  })

  it('a widget definition carries its defaults and settings', () => {
    expectTypeOf<AtriumWidgetDefinition['defaults']>().toEqualTypeOf<Record<string, unknown>>()
    expectTypeOf<AtriumWidgetSetting>().toEqualTypeOf<{ key: string, required: boolean }>()
  })

  it('screen.json and screen-tab.json are settings panel responses with their screen', () => {
    expectTypeOf<Sent<typeof screen>>().toExtend<AtriumSettingsPanelResponse>()
    expectTypeOf<Sent<typeof screenTab>>().toExtend<AtriumSettingsPanelResponse>()
  })

  it('settings.json is the settings list response with its screen', () => {
    expectTypeOf<Sent<typeof settings>>().toExtend<AtriumSettingsIndexResponse>()
  })
})

/*
 * The public types are aliases of the client generated from openapi.json
 * (AC 75), so the fixtures also satisfy the generated responses themselves:
 * a resource whose `schema()` drifts from what it sends fails here.
 */
type Json<Operation extends keyof operations, Status extends keyof operations[Operation]['responses']> =
  operations[Operation]['responses'][Status] extends { content: { 'application/json': infer Body } } ? Body : never

describe('the API contract fixtures against the generated client', () => {
  it('shell.json and shell-integrations.json are atrium.shell answers', () => {
    expectTypeOf<Sent<typeof shell>>().toExtend<Json<'atrium.shell', 200>>()
    expectTypeOf<Sent<typeof shellIntegrations>>().toExtend<Json<'atrium.shell', 200>>()
    expectTypeOf<Sent<typeof shell>['data']>().toExtend<Schemas['ShellResource']>()
  })

  it('dashboard.json is an atrium.dashboards.show answer', () => {
    expectTypeOf<Sent<typeof dashboard>>().toExtend<Widened<Json<'atrium.dashboards.show', 200>>>()
  })

  it('screen.json and screen-tab.json are atrium.settings.show answers', () => {
    expectTypeOf<Sent<typeof screen>>().toExtend<Json<'atrium.settings.show', 200>>()
    expectTypeOf<Sent<typeof screenTab>>().toExtend<Json<'atrium.settings.show', 200>>()
  })

  it('settings.json is an atrium.settings.index answer', () => {
    expectTypeOf<Sent<typeof settings>>().toExtend<Json<'atrium.settings.index', 200>>()
  })

  it('keeps the public names as aliases of the generated schemas', () => {
    expectTypeOf<AtriumDashboard>().toEqualTypeOf<Schemas['DashboardResource']>()
    expectTypeOf<AtriumPlacement>().toEqualTypeOf<Schemas['DashboardWidgetResource']>()
    expectTypeOf<AtriumWidgetDefinition>().toEqualTypeOf<Schemas['WidgetDefinitionResource']>()
    expectTypeOf<AtriumDashboardShare>().toEqualTypeOf<Schemas['DashboardShareResource']>()
    expectTypeOf<AtriumSearchResult>().toEqualTypeOf<Schemas['SearchResultResource']>()
    // A nav item's `live` is optional on the items a live resolver returns.
    expectTypeOf<Omit<Shell, 'navigation'>>().toExtend<Omit<Schemas['ShellResource'], 'navigation'>>()
    expectTypeOf<ScreenData>().toExtend<Omit<Schemas['ResolvedScreenResource'], 'path' | 'subject_type' | 'record'>>()
  })
})
