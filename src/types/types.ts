import type { Feature, MultiPolygon, Polygon } from 'geojson'

export interface MapCountry {
	id: number
	center: [number, number] | null
	name: string
	code: string
	path: string | null
	products: string[]
	feature: Feature<Polygon | MultiPolygon, CountryProperties>
}

export interface CountryProperties {
	name: string
	iso_a2?: string
	[key: string]: unknown // на случай дополнительных полей
}

export interface Product {
	code: string
	name: string
	color: string
	sort: number
}

export interface ExportCountry {
	name: string
	products: string[]
}

export interface ExportData {
	products: Product[]
	countries: Record<string, ExportCountry>
}

export interface ExportApiResponse {
	products: Product[]
	countries: (ExportCountry & { code: string })[]
}
