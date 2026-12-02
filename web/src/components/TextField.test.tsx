import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it } from 'vitest';
import { Button } from './Button';
import { TextField } from './TextField';

it('links the hint and the error to the input', () => {
  render(<TextField label="Quantity" hint="Whole units." error="Too many." />);
  const input = screen.getByLabelText('Quantity');

  expect(input).toHaveProperty('ariaInvalid', 'true');
  const described = (input.getAttribute('aria-describedby') ?? '')
    .split(' ')
    .map((id) => document.getElementById(id)?.textContent);
  expect(described).toEqual(expect.arrayContaining(['Whole units.', 'Too many.']));
});

it('shows and hides a password', async () => {
  render(<TextField label="Password" type="password" defaultValue="secret" />);
  const input = screen.getByLabelText('Password');

  expect(input.getAttribute('type')).toBe('password');
  await userEvent.click(screen.getByRole('button', { name: 'Show password' }));
  expect(input.getAttribute('type')).toBe('text');
  await userEvent.click(screen.getByRole('button', { name: 'Hide password' }));
  expect(input.getAttribute('type')).toBe('password');
});

it('disables a loading button, so it is pressed once', async () => {
  let presses = 0;
  render(
    <Button loading onPress={() => presses++}>
      Save
    </Button>,
  );

  await userEvent.click(screen.getByRole('button', { name: /Save/ }));
  expect(presses).toBe(0);
});
