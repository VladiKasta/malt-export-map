import assert from 'node:assert/strict'
import { test } from 'node:test'
import parseExportData from '../src/functions/parseExportData.ts'
import { mockExportData } from '../src/mocks/exportData.ts'

const allowed = new Set(['RU', 'KZ', 'BY', 'UZ', 'CN', 'TR', 'AB'])
const payload = () => ({
  products: [
    { code: 'malt', name: 'Солод', color: '#E9AE16', sort: 200 },
    { code: 'lentils', name: 'Чечевица', color: '#A1b2C3', sort: 100 },
  ],
  countries: [{ code: 'RU', name: 'Россия из API', products: ['malt', 'lentils', 'lentils'] }],
})

test('new product codes, names and colors come from API; ordering follows sort', () => {
  const data = payload()
  const before = structuredClone(data)
  const result = parseExportData(data, allowed)
  assert.deepEqual(result.products.map(product => product.code), ['lentils', 'malt'])
  assert.equal(result.products[0].name, 'Чечевица')
  assert.equal(result.products[0].color, '#A1b2C3')
  assert.equal(result.countries.RU.name, 'Россия из API')
  assert.deepEqual(result.countries.RU.products, ['lentils', 'malt'])
  assert.deepEqual(data, before)
})

test('empty API data and updated development mocks are accepted', () => {
  assert.deepEqual(parseExportData({ products: [], countries: [] }, allowed), { products: [], countries: {} })
  const result = parseExportData(mockExportData, allowed)
  assert.equal(result.products.length, 5)
  assert.equal(Object.keys(result.countries).length, 7)
})

test('sort is optional with a numeric default', () => {
  const data = payload()
  delete data.products[0].sort
  assert.equal(parseExportData(data, allowed).products[1].sort, 500)
})

test('old API response requires migration', () => {
  assert.throws(() => parseExportData({ RU: ['malt'] }, allowed), /products и countries/)
})

test('reject unknown product links, duplicate codes and countries outside the map', () => {
  let data = payload()
  data.countries[0].products.push('unknown')
  assert.throws(() => parseExportData(data, allowed), /неизвестное сырьё/)
  data = payload()
  data.products.push(data.products[0])
  assert.throws(() => parseExportData(data, allowed), /Повторяющийся код сырья/)
  data = payload()
  data.countries.push(data.countries[0])
  assert.throws(() => parseExportData(data, allowed), /Повторяющийся код страны/)
  data = payload()
  data.countries[0].code = 'XX'
  assert.throws(() => parseExportData(data, allowed), /код страны/)
})

test('validate product names, colors and sorting', () => {
  for (const changes of [{ name: '' }, { color: 'red' }, { sort: '100' }, { sort: Infinity }, { code: '' }]) {
    const data = payload()
    Object.assign(data.products[0], changes)
    assert.throws(() => parseExportData(data, allowed), /Некорректный вид сырья/)
  }
})
