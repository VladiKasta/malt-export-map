import type { ExportCountry, ExportData, Product } from '../types/types'

function isRecord(value: unknown): value is Record<string, unknown> {
	return typeof value === 'object' && value !== null && !Array.isArray(value)
}

export default function parseExportData(
	data: unknown,
	allowedCountryCodes: ReadonlySet<string>
): ExportData {
	if (!isRecord(data) || !Array.isArray(data.products) || !Array.isArray(data.countries)) {
		throw new Error('API должно вернуть массивы products и countries')
	}

	const productCodes = new Set<string>()
	const products: Product[] = data.products.map(value => {
		if (
			!isRecord(value) ||
			typeof value.code !== 'string' || !/^[a-z][a-z0-9_-]*$/.test(value.code) ||
			typeof value.name !== 'string' || !value.name.trim() ||
			typeof value.color !== 'string' || !/^#[0-9a-f]{6}$/i.test(value.color) ||
			(value.sort !== undefined && (typeof value.sort !== 'number' || !Number.isFinite(value.sort)))
		) {
			throw new Error('Некорректный вид сырья: нужны code, name, color (#RRGGBB) и числовой sort при его наличии')
		}
		if (productCodes.has(value.code)) {
			throw new Error(`Повторяющийся код сырья: ${value.code}`)
		}
		productCodes.add(value.code)
		return { code: value.code, name: value.name.trim(), color: value.color, sort: value.sort ?? 500 }
	})
	products.sort((a, b) => a.sort - b.sort)

	const countries = new Map<string, ExportCountry>()
	for (const value of data.countries) {
		if (!isRecord(value) || typeof value.code !== 'string' || !allowedCountryCodes.has(value.code)) {
			throw new Error(`Неизвестный или некорректный код страны: ${isRecord(value) ? String(value.code) : ''}`)
		}
		if (countries.has(value.code)) {
			throw new Error(`Повторяющийся код страны: ${value.code}`)
		}
		if (typeof value.name !== 'string' || !value.name.trim()) {
			throw new Error(`Не задано название страны ${value.code}`)
		}
		if (!Array.isArray(value.products) || !value.products.every(
			(code): code is string => typeof code === 'string' && productCodes.has(code)
		)) {
			throw new Error(`Некорректное или неизвестное сырьё для страны ${value.code}`)
		}
		const selectedCodes = new Set(value.products)
		countries.set(value.code, {
			name: value.name.trim(),
			products: products.filter(product => selectedCodes.has(product.code)).map(product => product.code),
		})
	}

	return { products, countries: Object.fromEntries(countries) }
}
