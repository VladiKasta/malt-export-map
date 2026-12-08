<script setup lang="ts">
import type { Product } from '../types/types'

defineProps<{
	products: Product[]
}>()
</script>

<template>
	<div class="map-legend"
		:style="{ '--legend-rows': Math.max(1, Math.ceil(products.length / 3)) }">
		<div
			v-for="product in products"
			:key="product.code"
			class="map-legend__item"
		>
			<span
				class="map-legend__marker"
				:style="{ backgroundColor: product.color }"
			/>

			<span class="map-legend__label">
				{{ product.name }}
			</span>
		</div>
	</div>
</template>

<style>
.map-legend {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 20px;

	padding: 20px 24px;

	border-top: 1px solid #e1e6df;
	background: #fff;
}

.map-legend__item {
	display: flex;
	align-items: center;
	gap: 12px;
	min-width: 0;
	overflow-wrap: anywhere;
}

.map-legend__marker {
	display: block;
	width: 28px;
	height: 28px;
	flex-shrink: 0;

	border: 1px solid #b8c3b7;
	border-radius: 50%;
}

.map-legend__label {
	font-size: 12px;
	font-weight: 400;
	color: #303030;
}

@media (max-width: 768px) {
	.map-legend {
		display: grid;
		grid-template-columns: repeat(3, minmax(0, 1fr));
		grid-template-rows: repeat(var(--legend-rows), auto);
		grid-auto-flow: column;
		gap: 16px 8px;
	}

	.map-legend__item {
		gap: 8px;
	}

	.map-legend__marker {
		width: 20px;
		height: 20px;
	}
}
</style>
