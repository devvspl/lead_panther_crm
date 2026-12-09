import './bootstrap';
import Chart from 'chart.js/auto';
window.Chart = Chart;
window.dispatchEvent(new Event('lp:chartjs-ready'));
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';

window.flatpickr = flatpickr;
