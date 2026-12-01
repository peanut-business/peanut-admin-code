import type { Component } from 'vue';
import {
  Aim, Bell, Box, Calendar, Collection, Connection, Cpu, CreditCard, DataAnalysis, Document,
  Files, Folder, Position, House, Key, List, Lock, Message, Monitor, OfficeBuilding, Setting,
  Tickets, Tools, User, UserFilled,
} from '@element-plus/icons-vue';
import { menuIcons as tenantIcons } from '../../../web/src/components/menu/menu-icons';

const icons: Record<string, Component> = {
  ...tenantIcons,
  Activity: DataAnalysis, Archive: Files, BadgeCheck: Aim, Bell, Box, Building2: OfficeBuilding,
  Calendar, ClipboardList: List, CodeXml: Cpu, CreditCard, Database: Files, FileSearch: Document,
  Folder, Globe: Position, House, KeyRound: Key, Landmark: OfficeBuilding, Layers: Collection,
  Library: Collection, ListTree: List, Lock, Mail: Message, Monitor, Network: Connection,
  PackageCheck: Box, Puzzle: Box, Settings: Setting, Shield: Lock, ShieldCheck: Lock,
  SlidersHorizontal: Tools, Tickets, UserCog: UserFilled, UserRound: User,
};

export const menuIconOptions = Object.keys(icons);
export const resolveMenuIcon = (key?: string): Component | undefined =>
  key && Object.hasOwn(icons, key) ? icons[key] : undefined;
