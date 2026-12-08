import type { ExportApiResponse } from '../types/types'

export const mockExportData: ExportApiResponse = {
	products: [
		{ code: 'malt', name: 'Солод', color: '#E9AE16', sort: 100 },
		{ code: 'hops', name: 'Хмель', color: '#609D38', sort: 200 },
		{ code: 'barley', name: 'Ячмень', color: '#EE7C24', sort: 300 },
		{ code: 'wheat', name: 'Пшеница', color: '#926039', sort: 400 },
		{ code: 'chickpeas', name: 'Нут', color: '#B79B77', sort: 500 },
	],
	countries: [
		{ code: 'RU', name: 'Россия', products: ['malt', 'barley'] },
		{ code: 'KZ', name: 'Казахстан', products: ['malt', 'hops', 'wheat'] },
		{ code: 'BY', name: 'Беларусь', products: ['malt'] },
		{ code: 'UZ', name: 'Узбекистан', products: ['malt', 'barley', 'chickpeas'] },
		{ code: 'CN', name: 'Китай', products: ['malt', 'hops'] },
		{ code: 'TR', name: 'Турция', products: ['barley', 'wheat', 'hops', 'chickpeas', 'malt'] },
		{ code: 'AB', name: 'Абхазия', products: ['malt'] },
	],
}
